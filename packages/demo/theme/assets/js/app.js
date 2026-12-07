import { defineManifest, fromMetaGlob, registerManifest } from '@studiometa/js-toolkit';
import '@studiometa/ui/autoload';
import '@studiometa/ui-mapbox/autoload';
import 'mapbox-gl/dist/mapbox-gl.css';
import '@mapbox/mapbox-gl-geocoder/dist/mapbox-gl-geocoder.css';

/**
 * Components are discovered, not wired.
 *
 * `import.meta.glob` hands Vite a lazy importer per file, `fromMetaGlob` normalises
 * that into the shape the loader wants, and `registerManifest` schedules the start.
 * The loader then mounts whatever `[data-component]` it finds in the markup and
 * fetches only those modules — so a component nobody uses on a page costs nothing.
 *
 * `@studiometa/ui/autoload` and `@studiometa/ui-mapbox/autoload` register their
 * packages' own manifests the same way, as a side effect of the import. Their
 * components are then available by name with no import here: `Fetch` and `Action`
 * on every archive, and the Mapbox components on the venue map, where `mapbox-gl` is
 * loaded only when a map mounts. The two stylesheets are small and static.
 */
const manifest = defineManifest({
  modules: fromMetaGlob(import.meta.glob('./components/*.js')),
});

registerManifest(manifest);

/**
 * `?foehn-browser-error` throws an error from this bundle, so the docs can show what
 * the browser error collector records and `wp foehn errors --browser` prints. The
 * collector sends it when the page becomes hidden: switch tab, then run
 * `ddev wp foehn errors --browser --group`. Not while `npm run dev` runs: the Vite
 * log covers development.
 */
if (new URLSearchParams(window.location.search).has('foehn-browser-error')) {
  setTimeout(() => {
    throw new TypeError('Demo browser error, thrown on purpose');
  });
}
