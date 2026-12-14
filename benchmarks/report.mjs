#!/usr/bin/env node
// Summarize the oha results of benchmarks/results/ as a Markdown table, and
// write benchmarks/results/summary.json.
//
// Usage: node benchmarks/report.mjs [--all]
//
// By default, only the latest timestamp of each label is used. With --all, the
// runs of all timestamps of a label are pooled.
import { existsSync, readdirSync, readFileSync, statSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const RESULTS = join(dirname(fileURLToPath(import.meta.url)), 'results');
const BASELINE = 'wp-default';
const LABEL_ORDER = ['wp-default', 'foehn', 'foehn-page-cache'];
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

if (data.size === 0) {
  console.error(`No results in ${RESULTS}. Run benchmarks/run.sh first.`);
  process.exit(1);
}

const labels = [...data.keys()].sort((a, b) => {
  const rank = (label) => (LABEL_ORDER.includes(label) ? LABEL_ORDER.indexOf(label) : LABEL_ORDER.length);
  return rank(a) - rank(b) || a.localeCompare(b);
});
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

const fmt = (value, digits = 1) => (value === null ? '–' : value.toFixed(digits));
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
console.log(lines.join('\n'));

const aborted = rows.filter((row) => row.aborted.length > 0);
if (aborted.length > 0) {
  console.log('\nAborted:');
  for (const row of aborted) for (const reason of row.aborted) console.log(`- ${row.label} \`${row.path}\` (${reason})`);
}

writeFileSync(
  join(RESULTS, 'summary.json'),
  `${JSON.stringify({ generatedAt: new Date().toISOString(), pooled: pool, baseline: BASELINE, rows }, null, 2)}\n`,
);
