### Added

- `ViteManifest::preloadFonts($entry, formats: ['woff2'], only: [])` preloads the web fonts of a Vite entry. It prints `<link rel="preload" as="font" crossorigin>` with the hashed URL of each font in `wp_head`, before the stylesheets, through the `wp_preload_resources` filter, so the text does not move when the font arrives. `only` takes `fnmatch()` patterns of the source file names, to preload only the fonts of the top of the page. Nothing is preloaded while the dev server runs. Call it in `wp_enqueue_scripts`, after `enqueue()`.
- `@studiometa/foehn-vite-plugin` adds to each CSS entry of the manifest the `assets` array of the files its stylesheet references, such as fonts, when Vite does not write it (Vite 6 and 7). Build the theme again to preload the fonts of a CSS entry.
