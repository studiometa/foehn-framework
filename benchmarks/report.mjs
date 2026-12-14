#!/usr/bin/env node
// Summarize the oha results of benchmarks/results/ as a Markdown table, and
// write benchmarks/results/summary.json. A second table summarizes the
// metrics-*.json files of metrics.sh (server-side times, memory, queries).
//
// Usage: node benchmarks/report.mjs [--all]
//
// By default, only the latest timestamp (or metrics file) of each label is used.
// With --all, the runs and the metrics samples of all timestamps are pooled.
import { existsSync, readdirSync, readFileSync, statSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const RESULTS = join(dirname(fileURLToPath(import.meta.url)), 'results');
// The reference: the same HTML as `timber` and `foehn`, in plain PHP templates.
// BENCH_BASELINE changes it. `wp-default` (Twenty Twenty-Five) has other HTML.
const BASELINE = process.env.BENCH_BASELINE || 'php-baseline';
const LABEL_ORDER = ['php-baseline', 'timber', 'sage', 'foehn', 'wp-default', 'foehn-page-cache', 'foehn-page-cache-php', 'wpsc-php'];
const pool = process.argv.includes('--all');

const dirs = (path) =>
  existsSync(path) ? readdirSync(path).filter((name) => statSync(join(path, name)).isDirectory()).sort() : [];
const readJson = (path) => JSON.parse(readFileSync(path, 'utf8'));

function median(values) {
  const sorted = values.filter((v) => typeof v === 'number' && Number.isFinite(v)).sort((a, b) => a - b);
  if (sorted.length === 0) return null;
  const middle = Math.floor(sorted.length / 2);
  return sorted.length % 2 ? sorted[middle] : (sorted[middle - 1] + sorted[middle]) / 2;
}

const toMs = (seconds) => (typeof seconds === 'number' ? seconds * 1000 : null);

// label -> path -> { loaded: [result], c1: [result], aborted: [reason], timestamps: Set }
const data = new Map();

for (const label of dirs(RESULTS)) {
  const timestamps = dirs(join(RESULTS, label));
  for (const timestamp of pool ? timestamps : timestamps.slice(-1)) {
    const runDir = join(RESULTS, label, timestamp);
    for (const urlDir of dirs(runDir)) {
      const dir = join(runDir, urlDir);
      if (!existsSync(join(dir, 'url.json'))) continue;
      const { path } = readJson(join(dir, 'url.json'));
      if (!data.has(label)) data.set(label, new Map());
      const byPath = data.get(label);
      if (!byPath.has(path)) byPath.set(path, { loaded: [], c1: [], aborted: [], timestamps: new Set() });
      const entry = byPath.get(path);
      entry.timestamps.add(timestamp);
      if (existsSync(join(dir, 'ABORTED'))) {
        entry.aborted.push(`${timestamp}: ${readFileSync(join(dir, 'ABORTED'), 'utf8').trim()}`);
        continue;
      }
      for (const file of readdirSync(dir).sort()) {
        if (/^run-\d+\.json$/.test(file)) entry.loaded.push(readJson(join(dir, file)));
        if (file === 'c1.json') entry.c1.push(readJson(join(dir, file)));
      }
    }
  }
}

// label -> [metrics file], from metrics.sh.
const metricsFiles = new Map();
for (const label of dirs(RESULTS)) {
  const files = readdirSync(join(RESULTS, label))
    .filter((name) => /^metrics-.*\.json$/.test(name))
    .sort();
  if (files.length > 0) metricsFiles.set(label, (pool ? files : files.slice(-1)).map((f) => join(RESULTS, label, f)));
}

if (data.size === 0 && metricsFiles.size === 0) {
  console.error(`No results in ${RESULTS}. Run benchmarks/run.sh or benchmarks/metrics.sh first.`);
  process.exit(1);
}

const byLabelOrder = (a, b) => {
  const rank = (label) => (LABEL_ORDER.includes(label) ? LABEL_ORDER.indexOf(label) : LABEL_ORDER.length);
  return rank(a) - rank(b) || a.localeCompare(b);
};
const labels = [...data.keys()].sort(byLabelOrder);
const paths = [...new Set(labels.flatMap((label) => [...data.get(label).keys()]))];

const rows = [];
for (const path of paths) {
  for (const label of labels) {
    const entry = data.get(label).get(path);
    if (!entry) continue;
    const { loaded, c1 } = entry;
    rows.push({
      label,
      path,
      timestamps: [...entry.timestamps],
      runs: loaded.length,
      aborted: entry.aborted,
      reqPerSec: median(loaded.map((r) => r.summary.requestsPerSec)),
      p50Ms: median(loaded.map((r) => toMs(r.latencyPercentiles.p50))),
      p95Ms: median(loaded.map((r) => toMs(r.latencyPercentiles.p95))),
      p99Ms: median(loaded.map((r) => toMs(r.latencyPercentiles.p99))),
      c1P50Ms: median(c1.map((r) => toMs(r.latencyPercentiles.p50))),
      ratioToBaseline: null,
    });
  }
}

for (const row of rows) {
  const baseline = rows.find((r) => r.path === row.path && r.label === BASELINE);
  if (baseline?.reqPerSec && row.reqPerSec !== null) row.ratioToBaseline = row.reqPerSec / baseline.reqPerSec;
}

const fmt = (value, digits = 1) => (value === null || value === undefined ? '–' : value.toFixed(digits));
const lines = [
  `| URL | Label | Runs | req/s | vs ${BASELINE} | p50 (ms) | p95 (ms) | p99 (ms) | c=1 p50 (ms) |`,
  '| --- | --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |',
];
for (const row of rows) {
  const runs = row.aborted.length > 0 ? `${row.runs} (aborted)` : String(row.runs);
  const ratio = row.ratioToBaseline === null ? '–' : `${row.ratioToBaseline.toFixed(2)}×`;
  lines.push(
    `| \`${row.path}\` | ${row.label} | ${runs} | ${fmt(row.reqPerSec)} | ${ratio} | ${fmt(row.p50Ms, 2)} | ${fmt(row.p95Ms, 2)} | ${fmt(row.p99Ms, 2)} | ${fmt(row.c1P50Ms, 2)} |`,
  );
}
if (rows.length > 0) console.log(lines.join('\n'));

const aborted = rows.filter((row) => row.aborted.length > 0);
if (aborted.length > 0) {
  console.log('\nAborted:');
  for (const row of aborted) for (const reason of row.aborted) console.log(`- ${row.label} \`${row.path}\` (${reason})`);
}

// Server-side metrics: the median and p95 of each metric over the requests
// with an X-Bench-Metrics header, per label and URL.
function percentile(values, p) {
  const sorted = values.filter((v) => typeof v === 'number' && Number.isFinite(v)).sort((a, b) => a - b);
  if (sorted.length === 0) return null;
  return sorted[Math.min(sorted.length - 1, Math.max(0, Math.ceil((p / 100) * sorted.length) - 1))];
}
const METRIC_KEYS = ['total', 'wp', 'mu', 'plugins', 'theme', 'boot', 'render', 'self', 'memPeakReal', 'memPeak', 'queries', 'files'];

const metricsRows = [];
for (const label of [...metricsFiles.keys()].sort(byLabelOrder)) {
  const files = metricsFiles.get(label).map(readJson);
  const samples = files.flatMap((file) => file.samples);
  for (const path of [...new Set(samples.map((s) => s.path))]) {
    const on = samples.filter((s) => s.path === path && s.pass === 'on');
    const off = samples.filter((s) => s.path === path && s.pass === 'off');
    const measured = on.filter((s) => s.metrics);
    const row = {
      label,
      path,
      timestamps: files.map((file) => file.timestamp),
      requests: on.length,
      applicable: measured.length > 0,
      measured: measured.length,
      cache: [...new Set(on.map((s) => [s.cache, s.via].filter(Boolean).join(' via ') || '-'))],
      opcache: {},
      curlOffMs: { median: percentile(off.map((s) => s.curlMs), 50), p95: percentile(off.map((s) => s.curlMs), 95) },
      curlOnMs: { median: percentile(on.map((s) => s.curlMs), 50), p95: percentile(on.map((s) => s.curlMs), 95) },
      overheadMs: null,
      metrics: {},
    };
    if (row.curlOffMs.median !== null && row.curlOnMs.median !== null) {
      row.overheadMs = row.curlOnMs.median - row.curlOffMs.median;
    }
    for (const s of measured) row.opcache[s.metrics.opcache] = (row.opcache[s.metrics.opcache] ?? 0) + 1;
    for (const key of METRIC_KEYS) {
      const values = measured.map((s) => s.metrics[key]);
      row.metrics[key] = { median: percentile(values, 50), p95: percentile(values, 95) };
    }
    metricsRows.push(row);
  }
}

if (metricsRows.length > 0) {
  const both = (m, digits = 1) => (m.median === null ? '–' : `${fmt(m.median, digits)} / ${fmt(m.p95, digits)}`);
  const mib = (m) => ({
    median: m.median === null ? null : m.median / 1048576,
    p95: m.p95 === null ? null : m.p95 / 1048576,
  });
  const metricLines = [
    '',
    'Server-side metrics (metrics.sh), median / p95. Times in ms from REQUEST_TIME_FLOAT; memory in MiB.',
    '',
    '| URL | Label | n | total | to mu-plugins | to plugins | theme functions.php | after_setup_theme→wp_loaded | render | peak mem (real) | peak mem | queries | files | OPcache | probe at shutdown | curl on − off (ms) |',
    '| --- | --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | --- | ---: | ---: |',
  ];
  const paths = [...new Set(metricsRows.map((row) => row.path))];
  for (const path of paths) {
    for (const row of metricsRows.filter((r) => r.path === path)) {
      if (!row.applicable) {
        metricLines.push(
          `| \`${row.path}\` | ${row.label} | ${row.requests} | n/a: no PHP render (${row.cache.join(', ')}) | | | | | | | | | | | | |`,
        );
        continue;
      }
      const m = row.metrics;
      const opcache = Object.entries(row.opcache)
        .map(([status, n]) => `${status} ×${n}`)
        .join(', ');
      metricLines.push(
        `| \`${row.path}\` | ${row.label} | ${row.measured} | ${both(m.total, 2)} | ${both(m.mu, 2)} | ${both(m.plugins, 2)} | ${both(m.theme, 2)} | ${both(m.boot, 2)} | ${both(m.render, 2)} | ${both(mib(m.memPeakReal))} | ${both(mib(m.memPeak))} | ${both(m.queries, 0)} | ${both(m.files, 0)} | ${opcache} | ${both(m.self, 2)} | ${fmt(row.overheadMs, 2)} |`,
      );
    }
  }
  console.log(metricLines.join('\n'));
}

writeFileSync(
  join(RESULTS, 'summary.json'),
  `${JSON.stringify({ generatedAt: new Date().toISOString(), pooled: pool, baseline: BASELINE, rows, metrics: metricsRows }, null, 2)}\n`,
);
