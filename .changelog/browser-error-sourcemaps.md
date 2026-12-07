### Added

- `wp foehn errors --browser` maps the frames of a browser error sample of the current build to the theme's source files, through the source maps of the build: `dist/assets/app-B1x_9aQz.js:1:2345` becomes `assets/js/app.js:12:5 mountCard()`. A sample of an earlier build keeps its built frames, and its line says so beside its build id. JSON has a new `frames` field: `mapped`, `not mapped: earlier build` or `not mapped: no source map`.
- The runtime image answers 404 for every `.map` file.

### Changed

- **Breaking:** `@studiometa/foehn-vite-plugin` sets `build.sourcemap` to `'hidden'` by default: a build writes a `.map` beside each built file in `dist`, with no comment that points at it. A map holds the source code of the theme. A site served by its own nginx, such as a Forge site, must add `location ~* \.map$ { return 404; }` to its `server` block, before the other regex locations, or the maps are public. A site on the runtime image has nothing to change. Set `build.sourcemap: false` in `vite.config.js` to write no maps.

### Dependencies

- `studiometa/foehn` requires `spatie/sourcemaps-lookup` `^1.0`.
