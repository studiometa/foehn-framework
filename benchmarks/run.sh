#!/usr/bin/env bash
# Load test each path of urls.txt with oha, and save the raw JSON results.
#
# Usage: benchmarks/run.sh <label> [base_url]
#
# For each path: a warm-up run (discarded), RUNS measured runs at CONCURRENCY,
# then one run at concurrency 1 for the unloaded latency. Results go to
# benchmarks/results/<label>/<timestamp>/<nn-path>/{run-N,c1}.json.
#
# Environment variables (defaults in brackets):
#   WARMUP       duration of the warm-up run [10s]
#   DURATION     duration of each measured run [20s]
#   RUNS         number of measured runs at CONCURRENCY [5]
#   CONCURRENCY  connections of the measured runs [16]
#   C1_DURATION  duration of the run at concurrency 1 [$DURATION]
#   URLS_FILE    file with one path per line [benchmarks/urls.txt]
#   OHA_IMAGE    oha Docker image [ghcr.io/hatoo/oha:1.17.0]
#   OHA_CPUS     CPUs for the load generator [4-7]
set -euo pipefail

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

if [[ $# -lt 1 || $# -gt 2 ]]; then
  echo "Usage: $0 <label> [base_url]" >&2
  exit 64
fi

LABEL="$1"
BASE_URL="${2:-http://127.0.0.1:${BENCH_PORT:-8081}}"
BASE_URL="${BASE_URL%/}"

WARMUP="${WARMUP:-10s}"
DURATION="${DURATION:-20s}"
RUNS="${RUNS:-5}"
CONCURRENCY="${CONCURRENCY:-16}"
C1_DURATION="${C1_DURATION:-$DURATION}"
URLS_FILE="${URLS_FILE:-$DIR/urls.txt}"
OHA_IMAGE="${OHA_IMAGE:-ghcr.io/hatoo/oha:1.17.0}"
OHA_CPUS="${OHA_CPUS:-4-7}"

if [[ ! "$LABEL" =~ ^[A-Za-z0-9._-]+$ ]]; then
  echo "Error: the label can only contain letters, digits, '.', '_' and '-'." >&2
  exit 64
fi
if [[ ! -f "$URLS_FILE" ]]; then
  echo "Error: $URLS_FILE does not exist." >&2
  exit 66
fi

TIMESTAMP="$(date -u +%Y%m%dT%H%M%SZ)"
OUT="$DIR/results/$LABEL/$TIMESTAMP"
mkdir -p "$OUT"

docker image inspect "$OHA_IMAGE" >/dev/null 2>&1 || docker pull -q "$OHA_IMAGE" >/dev/null

# run_oha <output file> <concurrency> <duration> <url>
# -w waits for the requests in flight at the deadline, so that they are not
# counted as errors.
run_oha() {
  docker run --rm --network host --cpuset-cpus="$OHA_CPUS" "$OHA_IMAGE" \
    --no-tui --output-format json -w \
    -c "$2" -z "$3" "$4" >"$1"
}

# Print the problems of a result and return 1 when it has a non-2xx response,
# an error, or no response at all.
check() {
  node -e '
    const r = JSON.parse(require("fs").readFileSync(process.argv[1], "utf8"));
    const codes = r.statusCodeDistribution ?? {};
    const bad = [];
    for (const [code, n] of Object.entries(codes)) {
      if (!/^2\d\d$/.test(code)) bad.push(`${n} x HTTP ${code}`);
    }
    for (const [error, n] of Object.entries(r.errorDistribution ?? {})) {
      bad.push(`${n} x ${error}`);
    }
    if (Object.keys(codes).length === 0 && bad.length === 0) bad.push("no response");
    if (bad.length > 0) {
      console.log(bad.join(", "));
      process.exit(1);
    }
  ' "$1"
}

# Print one line with the main numbers of a result.
summary() {
  node -e '
    const r = JSON.parse(require("fs").readFileSync(process.argv[1], "utf8"));
    const p = r.latencyPercentiles;
    const ms = (s) => (s * 1000).toFixed(2).padStart(8);
    const rps = r.summary.requestsPerSec.toFixed(1).padStart(10);
    console.log(`   ${process.argv[2].padEnd(7)} ${rps} req/s  p50 ${ms(p.p50)} ms  p95 ${ms(p.p95)} ms  p99 ${ms(p.p99)} ms`);
  ' "$1" "$2"
}

cat >"$OUT/meta.json" <<JSON
{
  "label": "$LABEL",
  "baseUrl": "$BASE_URL",
  "timestamp": "$TIMESTAMP",
  "warmup": "$WARMUP",
  "duration": "$DURATION",
  "runs": $RUNS,
  "concurrency": $CONCURRENCY,
  "c1Duration": "$C1_DURATION",
  "ohaImage": "$OHA_IMAGE",
  "ohaCpus": "$OHA_CPUS"
}
JSON

echo "Label: $LABEL, base URL: $BASE_URL"
echo "Warm-up $WARMUP, then $RUNS x $DURATION at c=$CONCURRENCY, then $C1_DURATION at c=1"

aborted=0
index=0
while IFS= read -r line || [[ -n "$line" ]]; do
  # Remove comments and spaces, and skip empty lines.
  path="${line%%#*}"
  path="${path//[[:space:]]/}"
  [[ -z "$path" ]] && continue
  [[ "$path" != /* ]] && path="/$path"

  index=$((index + 1))
  name="$(sed -E 's/[^A-Za-z0-9]+/-/g; s/^-+//; s/-+$//' <<<"$path")"
  dir="$OUT/$(printf '%02d' "$index")-${name:-root}"
  mkdir -p "$dir"
  url="$BASE_URL$path"
  printf '{ "path": "%s", "url": "%s" }\n' "$path" "$url" >"$dir/url.json"

  echo
  echo "== $path"

  steps=("warmup:$CONCURRENCY:$WARMUP")
  for i in $(seq 1 "$RUNS"); do
    steps+=("run-$i:$CONCURRENCY:$DURATION")
  done
  steps+=("c1:1:$C1_DURATION")

  for step in "${steps[@]}"; do
    IFS=: read -r step_name c d <<<"$step"
    file="$dir/$step_name.json"
    run_oha "$file" "$c" "$d" "$url"
    if ! reason="$(check "$file")"; then
      echo "   ABORTED at $step_name: $reason" >&2
      echo "$step_name: $reason" >"$dir/ABORTED"
      aborted=$((aborted + 1))
      break
    fi
    summary "$file" "$step_name"
  done
  # The warm-up result is not used.
  rm -f "$dir/warmup.json"
done <"$URLS_FILE"

echo
echo "Results: $OUT"
if [[ $aborted -gt 0 ]]; then
  echo "$aborted path(s) aborted because of non-2xx responses or errors." >&2
  exit 1
fi
