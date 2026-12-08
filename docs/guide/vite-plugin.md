# Vite Plugin

A WordPress theme serves its built assets from the theme folder, and PHP must know the file name of each build. In development, the pages come from WordPress but the scripts must come from the Vite dev server. `@studiometa/foehn-vite-plugin` connects the two sides: it configures Vite for a WordPress theme, and writes the files that [`ViteManifest`](/api/vite-manifest) reads in PHP.

```ts
// vite.config.ts
import { defineConfig } from "vite";
import foehn from "@studiometa/foehn-vite-plugin";

export default defineConfig({
  plugins: [
    foehn({
      input: ["theme/assets/js/app.js", "theme/assets/css/app.css"],
      reload: ["theme/templates/**/*.twig", "theme/app/**/*.php"],
      outDir: "theme/dist",
    }),
  ],
});
```

In a build, Vite writes the bundles and `.vite/manifest.json` to `theme/dist`. In development, the plugin writes a `hot` file with the URL of the dev server. `ViteManifest::fromTheme()` reads the manifest or the `hot` file, and enqueues the right URLs. See [Assets](/guide/assets).

## Installation

```bash
npm install -D @studiometa/foehn-vite-plugin vite
```

The plugin works with Vite 6, 7 and 8. The starter already has it. The package has a default export and a named export, `foehn`, and it exports the types `FoehnPluginOptions` and `ResolvedFoehnPluginOptions`.

## Options

| Option     | Type                 | Default                   | Description                                                                               |
| ---------- | -------------------- | ------------------------- | ----------------------------------------------------------------------------------------- |
| `input`    | `string \| string[]` | _required_                | Glob patterns of the entry points, relative to `themeDir`.                                |
| `reload`   | `string \| string[]` | `["templates/**/*.twig"]` | Glob patterns of the files that reload the page when they change, relative to `themeDir`. |
| `outDir`   | `string`             | `"dist"`                  | The output directory, resolved from `themeDir`.                                           |
| `themeDir` | `string`             | `process.cwd()`           | The directory that `input`, `reload` and `outDir` are relative to.                        |
| `hotFile`  | `string`             | `"hot"`                   | The name of the hot file, in `outDir`. Give the same name to `ViteManifest::fromTheme()`. |

`outDir` must be inside the theme folder: WordPress serves only the theme, so a build beside it is never served.

## What the plugin sets

The plugin sets these Vite options. A value set in `vite.config.ts` wins over each one.

| Vite option                 | Value                    | Why                                                                                                                                   |
| --------------------------- | ------------------------ | ------------------------------------------------------------------------------------------------------------------------------------- |
| `build.manifest`            | `true`                   | `ViteManifest` reads `.vite/manifest.json` to find the file of each entry.                                                            |
| `build.outDir`              | `outDir` from `themeDir` | The build goes into the theme.                                                                                                        |
| `build.rollupOptions.input` | The files of `input`     | The globs become the entries.                                                                                                         |
| `base`                      | `'./'` in a build        | The chunks of a dynamic `import()` and their `modulepreload` hints load from the URL of the bundle, under the theme.                  |
| `publicDir`                 | `false`                  | `public/` holds the files that the [installer](/guide/installer) copies to the document root. Vite must not copy them into the build. |
| `build.sourcemap`           | `'hidden'`               | Each built file gets a `.map` with no `sourceMappingURL` comment. `wp foehn errors --browser` reads the maps of the current build.    |
| `server.forwardConsole`     | `true` (Vite 8)          | The page sends its console errors and uncaught errors to the dev server.                                                              |

## Development

`vite dev` starts the dev server. The plugin:

- writes the `hot` file in `outDir`, and creates `outDir` when needed. It removes the file when the server stops, also on Ctrl+C, and at the end of a build;
- reloads the page when a file of `reload` changes, such as a Twig template or a PHP class;
- with a `.ddev/config.yaml` file, proxies the requests that Vite cannot serve, such as the WordPress pages, to the DDEV site, and adds the DDEV site to `server.cors`.

With Vite 8, the plugin writes the browser errors of the page to `browser-errors.jsonl` in `outDir`, with the source file and line. `wp foehn errors --browser` reads it. See [The Vite dev server](/guide/browser-errors#the-vite-dev-server). Set `server.forwardConsole: false` to turn it off. Vite 6 and 7 send nothing.

## Build

`vite build` writes the bundles, the manifest and the hidden source maps in `outDir`. For a CSS entry, the plugin also writes the `assets` array of the manifest chunk from the `url()` references of the stylesheet, when Vite did not. `ViteManifest::preloadFonts()` reads this array to preload the fonts of an entry.

## Next steps

- [Assets](/guide/assets): enqueue the entries in PHP.
- [`ViteManifest`](/api/vite-manifest): the PHP API.
- [Browser Errors](/guide/browser-errors): read the errors of the page from a terminal.
