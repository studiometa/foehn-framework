### Added

- `TimberConfig(twigCache: …)` keeps the compiled Twig templates in `wp-content/cache/foehn/twig`, through the `timber/twig/environment/options` filter at priority 5. The value is `true`, `false` or `'production'` (default): `'production'` turns the cache on in the `production` environment only. A project that turned the cache on with its own filter can remove that filter. See [TimberConfig](https://studiometa.github.io/foehn-framework/api/timber-config#twig-cache).
- `wp foehn verify --profile=production` has a `twig-cache` check. It fails when the Twig cache is on and Twig cannot write its directory.

### Changed

- The Twig cache is on in production by default, so Timber does not compile each template on each request. A template edited on the server is not seen until `wp foehn cache:clear` runs. A deploy clears the cache: `composer install` removes `wp-content/cache/foehn/`, and `wp foehn deploy` runs `cache:clear`. To keep the previous behavior, return `new TimberConfig(twigCache: false)` from `app/timber.config.php`.
- `wp foehn cache:clear` also deletes the compiled Twig templates, also when the Twig cache is off. `cache:clear --page=<url>` keeps them.
