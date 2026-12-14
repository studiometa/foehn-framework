#!/usr/bin/env bash
# Measure what PHP does for each URL, in a pass of its own, with sequential
# requests. Run it after scenario.sh, before or after run.sh, never during it.
#
#   benchmarks/metrics.sh <label>
#
# 1. Without the metrics plugin: METRICS_WARM requests, then METRICS_REQUESTS
#    requests per URL, timed by curl (the reference for the overhead).
# 2. Copies wp/metrics.php (in the image at /opt/bench/metrics.php) to the
#    must-use plugins, and does the same requests again. Each response carries
#    an `X-Bench-Metrics` header with the times, memory, queries and files of
#    the request.
# 3. Removes the plugin.
#
# The result goes to benchmarks/results/<label>/metrics-<timestamp>.json. A URL
# answered without WordPress (a page cache hit) has no header: it is marked
# "not applicable".
#
# Environment variables (defaults in brackets):
#   METRICS_REQUESTS  measured requests per URL and per pass [50]
#   METRICS_WARM      warm-up requests per URL and per pass [5]
#   URLS_FILE         file with one path per line [benchmarks/urls.txt]
#   BENCH_URL         base URL [http://127.0.0.1:$BENCH_PORT]
set -euo pipefail

cd "$(dirname "$0")"

if [[ $# -ne 1 || ! "$1" =~ ^[A-Za-z0-9._-]+$ ]]; then
    echo "Usage: $0 <label>   (letters, digits, '.', '_' and '-')" >&2
    exit 64
fi
label="$1"

export BENCH_PROJECT="${BENCH_PROJECT:-foehn-bench}" BENCH_PORT="${BENCH_PORT:-8081}"
export COMPOSE_PROJECT_NAME="$BENCH_PROJECT"
base_url="${BENCH_URL:-http://127.0.0.1:$BENCH_PORT}"
base_url="${base_url%/}"
requests="${METRICS_REQUESTS:-50}"
warm="${METRICS_WARM:-5}"
urls_file="${URLS_FILE:-urls.txt}"

paths=()
while IFS= read -r line || [[ -n "$line" ]]; do
    path="${line%%#*}"
    path="${path//[[:space:]]/}"
    [[ -z "$path" ]] && continue
    [[ "$path" != /* ]] && path="/$path"
    paths+=("$path")
done < "$urls_file"

compose() { docker compose -f compose.yml "$@"; }
as_root() { compose exec -T -u root -w /app wordpress sh -c "$1"; }

plugin=/app/web/wp-content/mu-plugins/00-bench-metrics.php
plugin_off() { as_root "rm -f $plugin"; }
# The plugin is removed even when the script stops on an error.
trap plugin_off EXIT

timestamp="$(date -u +%Y%m%dT%H%M%SZ)"
out_dir="results/$label"
mkdir -p "$out_dir"
samples="$(mktemp)"
trap 'plugin_off; rm -f "$samples"' EXIT

# One line per request: pass, path, status, curl total (s), metrics header,
# X-Foehn-Cache, X-Foehn-Cache-Via.
measure() {
    local pass="$1" path headers
    for path in "${paths[@]}"; do
        for _ in $(seq 1 "$warm"); do
            curl -fsS -o /dev/null "$base_url$path"
        done
        printf '  %-4s %-26s ' "$pass" "$path"
        for _ in $(seq 1 "$requests"); do
            headers="$(curl -sS -o /dev/null -D - -w 'curl-total: %{time_total}\ncurl-status: %{http_code}\n' "$base_url$path" | tr -d '\r')"
            node -e '
                const [pass, path, raw] = process.argv.slice(1);
                const h = {};
                for (const line of raw.split("\n")) {
                    const i = line.indexOf(":");
                    if (i > 0) h[line.slice(0, i).toLowerCase()] = line.slice(i + 1).trim();
                }
                console.log(JSON.stringify({
                    pass, path,
                    status: Number(h["curl-status"]),
                    curlMs: Number(h["curl-total"]) * 1000,
                    metrics: h["x-bench-metrics"] ? JSON.parse(h["x-bench-metrics"]) : null,
                    cache: h["x-foehn-cache"] ?? null,
                    via: h["x-foehn-cache-via"] ?? null,
                }));
            ' "$pass" "$path" "$headers" >> "$samples"
        done
        echo "done"
    done
}

echo "==> Metrics for $label on $base_url: $requests requests per URL after $warm warm-ups"
plugin_off
echo "==> Pass without the plugin"
measure off
# -p keeps the old mtime: OPcache does not cache a file changed less than
# opcache.file_update_protection (2 s) ago.
as_root "cp -p /opt/bench/metrics.php $plugin"
echo "==> Pass with the plugin"
measure on
plugin_off

out="$out_dir/metrics-$timestamp.json"
node - "$samples" "$out" "$label" "$timestamp" "$base_url" "$requests" "$warm" << 'NODE'
const fs = require('node:fs');
const [samplesFile, out, label, timestamp, baseUrl, requests, warm] = process.argv.slice(2);
const samples = fs.readFileSync(samplesFile, 'utf8').trim().split('\n').filter(Boolean).map((l) => JSON.parse(l));

// Nearest-rank percentile.
const pct = (values, p) => {
    const v = values.filter((x) => typeof x === 'number' && Number.isFinite(x)).sort((a, b) => a - b);
    if (v.length === 0) return null;
    return v[Math.min(v.length - 1, Math.max(0, Math.ceil((p / 100) * v.length) - 1))];
};
const stats = (values) => ({ median: pct(values, 50), p95: pct(values, 95) });
const KEYS = ['total', 'wp', 'mu', 'plugins', 'theme', 'boot', 'render', 'self', 'memPeakReal', 'memPeak', 'queries', 'files'];

const urls = [];
for (const path of [...new Set(samples.map((s) => s.path))]) {
    const off = samples.filter((s) => s.path === path && s.pass === 'off');
    const on = samples.filter((s) => s.path === path && s.pass === 'on');
    const withMetrics = on.filter((s) => s.metrics);
    const entry = {
        path,
        statuses: [...new Set([...off, ...on].map((s) => s.status))],
        requests: on.length,
        applicable: withMetrics.length > 0,
        reason: null,
        curlOffMs: stats(off.map((s) => s.curlMs)),
        curlOnMs: stats(on.map((s) => s.curlMs)),
        overheadMs: null,
        metrics: null,
        opcache: null,
        cache: [...new Set(on.map((s) => [s.cache, s.via].filter(Boolean).join(' via ') || '-'))],
    };
    entry.overheadMs = entry.curlOnMs.median !== null && entry.curlOffMs.median !== null
        ? entry.curlOnMs.median - entry.curlOffMs.median
        : null;
    if (withMetrics.length < on.length) {
        entry.reason = withMetrics.length === 0
            ? 'not applicable: no PHP render (page cache hit before mu-plugins, or nginx)'
            : `${on.length - withMetrics.length} of ${on.length} responses without metrics`;
    }
    if (entry.applicable) {
        entry.metrics = Object.fromEntries(KEYS.map((k) => [k, stats(withMetrics.map((s) => s.metrics[k]))]));
        const counts = {};
        for (const s of withMetrics) counts[s.metrics.opcache] = (counts[s.metrics.opcache] ?? 0) + 1;
        entry.opcache = counts;
        entry.theme = [...new Set(withMetrics.map((s) => s.metrics.stylesheet))].join(',');
    }
    urls.push(entry);
}

fs.writeFileSync(out, `${JSON.stringify({
    label, timestamp, baseUrl,
    requests: Number(requests), warm: Number(warm),
    units: { times: 'ms', memory: 'bytes' },
    urls,
    samples,
}, null, 2)}\n`);

const f = (v, d = 1) => (v === null || v === undefined ? '–' : v.toFixed(d));
const mb = (v) => (v === null ? '–' : (v / 1048576).toFixed(1));
for (const u of urls) {
    if (!u.applicable) {
        console.log(`  ${u.path.padEnd(26)} ${u.reason}; curl p50 ${f(u.curlOnMs.median, 2)} ms (${u.cache.join(', ')})`);
        continue;
    }
    const m = u.metrics;
    console.log(`  ${u.path.padEnd(26)} total ${f(m.total.median, 2)} ms (p95 ${f(m.total.p95, 2)})  theme ${f(m.theme.median, 2)}  boot ${f(m.boot.median, 2)}  render ${f(m.render.median, 2)}  mem ${mb(m.memPeakReal.median)} MB  queries ${m.queries.median}  files ${m.files.median}  opcache ${JSON.stringify(u.opcache)}  overhead ${f(u.overheadMs, 2)} ms`);
    if (u.reason) console.log(`  ${''.padEnd(26)} ${u.reason}`);
}
console.log(`Result: ${out}`);
NODE
