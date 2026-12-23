// Writes one redirect page for each HTML page of the built docs.
//
// The docs moved from https://studiometa.github.io/foehn-framework/ to
// https://foehn.studiometa.dev. GitHub Pages serves these pages at the old
// paths: each one sends the reader (and search engines, with the canonical
// link) to the same page on the new domain.
//
// Usage: node scripts/docs-redirects.mjs <dist> <out> <origin>

import { mkdir, readdir, writeFile } from "node:fs/promises";
import { dirname, join, relative } from "node:path";

const [dist, out, origin] = process.argv.slice(2);

if (!dist || !out || !origin) {
  console.error("Usage: node scripts/docs-redirects.mjs <dist> <out> <origin>");
  process.exit(1);
}

const escape = (value) =>
  value.replaceAll("&", "&amp;").replaceAll('"', "&quot;").replaceAll("<", "&lt;");

const page = (url) => `<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Føhn documentation moved</title>
<link rel="canonical" href="${escape(url)}">
<meta http-equiv="refresh" content="0; url=${escape(url)}">
<script>location.replace(${JSON.stringify(url)} + location.search + location.hash)</script>
</head>
<body>
<p>The Føhn documentation moved to <a href="${escape(url)}">${escape(url)}</a>.</p>
</body>
</html>
`;

let count = 0;

for (const entry of await readdir(dist, { recursive: true, withFileTypes: true })) {
  if (!entry.isFile() || !entry.name.endsWith(".html")) continue;

  const file = relative(dist, join(entry.parentPath, entry.name));
  // VitePress links to the pages without the extension: index.html is the
  // folder, and guide/demo.html is guide/demo.
  const path = file.replace(/(^|\/)index\.html$/, "$1").replace(/\.html$/, "");
  const target = join(out, file);

  await mkdir(dirname(target), { recursive: true });
  await writeFile(target, page(`${origin}/${path}`));
  count++;
}

console.log(`Wrote ${count} redirect pages to ${out}.`);
