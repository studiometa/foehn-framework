# Configuration

Each part of Føhn reads its settings from one config class: `DiscoveryConfig` for the discovery cache, `PageCacheConfig` for the page cache, and so on. All settings have a default, so a project changes only what it needs. To change a setting, return a config object from a `*.config.php` file in your app directory.

## How Config Files Work

Føhn reads every file matching the `*.config.php` pattern in the directories it discovers. Each file must return a config class instance:

```php
<?php
// app/timber.config.php

use Studiometa\Foehn\Config\TimberConfig;

return new TimberConfig(
    templatesDir: ['views', 'templates'],
);
```

Føhn registers the returned instance in the container, under its own class and any interface it implements, so anything asking for a `TimberConfig` receives yours. If no config file is found, sensible defaults are used.

Installed packages are read before your own files, so a package can ship defaults that your project overrides.

To read a setting, inject its config class in a constructor, or get it from the container with `app(TimberConfig::class)`. Føhn has no `config('key')` helper.

### Per-environment files

A file can be named for an environment, and is then read only in that one, as reported by [`wp_get_environment_type()`](https://developer.wordpress.org/reference/functions/wp_get_environment_type/):

| File                              | Also accepted                      | Read when the environment is |
| --------------------------------- | ---------------------------------- | ---------------------------- |
| `discovery.config.php`            |                                    | always                       |
| `discovery.local.config.php`      |                                    | `local`                      |
| `discovery.dev.config.php`        | `discovery.development.config.php` | `development`                |
| `discovery.staging.config.php`    | `discovery.stg.config.php`         | `staging`                    |
| `discovery.production.config.php` | `discovery.prod.config.php`        | `production`                 |

When WordPress is not loaded, the environment is `production`, as WordPress does by default.

The environment's own file wins over the plain file beside it, so the plain one holds what every environment shares:

```php
<?php
// app/discovery.config.php — the default everywhere

use Studiometa\Foehn\Config\DiscoveryConfig;
use Tempest\Discovery\DiscoveryCacheStrategy;

return new DiscoveryConfig(cacheStrategy: DiscoveryCacheStrategy::NONE);
```

```php
<?php
// app/discovery.production.config.php — production caches discovery

use Studiometa\Foehn\Config\DiscoveryConfig;
use Tempest\Discovery\DiscoveryCacheStrategy;

return new DiscoveryConfig(cacheStrategy: DiscoveryCacheStrategy::FULL);
```

::: warning
A config file replaces the object of its class, it does not merge into it. Each concern has its own config class, so a file for one environment changes that concern only: `trace.staging.config.php` turns on the request traces of a staging site and leaves the hooks, the discovery cache and the error log alone.
:::

## Available Config Classes

### FoehnConfig — Global Settings

Debug mode, opt-in hooks and the CLI namespace.

```php
<?php
// app/foehn.config.php

use Studiometa\Foehn\Config\FoehnConfig;
use Studiometa\Foehn\Hooks\Cleanup\CleanHeadTags;

return new FoehnConfig(
    debug: WP_DEBUG,
    hooks: [CleanHeadTags::class],
);
```

| Property       | Type                         | Default | Description                                                                                                   |
| -------------- | ---------------------------- | ------- | ------------------------------------------------------------------------------------------------------------- |
| `debug`        | `bool`                       | `false` | Show the notices of Føhn as PHP warnings. See [`debug`](/api/foehn-config#debug) for the list.                |
| `hooks`        | `list<class-string\|object>` | `[]`    | Opt-in hook classes: a class name, or an instance with options. See [Hook options](/guide/hooks#hook-options) |
| `cliNamespace` | `string`                     | `'app'` | The WP-CLI command the project's `#[AsCliCommand]` classes go under: `wp app <name>`                          |

See [FoehnConfig API](/api/foehn-config) for details.

### DiscoveryConfig — Discovery Cache

```php
<?php
// app/discovery.config.php

use Studiometa\Foehn\Config\DiscoveryConfig;
use Tempest\Discovery\DiscoveryCacheStrategy;

return new DiscoveryConfig(cacheStrategy: DiscoveryCacheStrategy::FULL);
```

| Property        | Type                     | Default | Description              |
| --------------- | ------------------------ | ------- | ------------------------ |
| `cacheStrategy` | `DiscoveryCacheStrategy` | `NONE`  | Discovery cache strategy |
| `cachePath`     | `?string`                | `null`  | Custom cache path        |

See [DiscoveryConfig API](/api/discovery-config) and [Discovery Cache](/guide/discovery-cache) for details.

### ImageConfig — Image Transformer

```php
<?php
// app/image.config.php

use Studiometa\Foehn\Config\ImageConfig;
use Studiometa\Foehn\Images\GlideTransformer;

return new ImageConfig(transformer: GlideTransformer::class);
```

| Property      | Type            | Default | Description                                                                          |
| ------------- | --------------- | ------- | ------------------------------------------------------------------------------------ |
| `transformer` | `?class-string` | `null`  | The `ImageTransformer` class `image_url()` uses. `null` gives back the URL unchanged |

See [ImageConfig API](/api/image-config) and [Images](/guide/images) for details.

### GlideConfig — Image Transforms

Sets the options of the Glide transformer: the image library, the quality and the grid of sizes. It applies when `ImageConfig` uses `GlideTransformer`.

```php
<?php
// app/glide.config.php

use Studiometa\Foehn\Images\GlideConfig;

return new GlideConfig(driver: 'imagick', quality: 80);
```

| Property  | Type     | Default | Description                                              |
| --------- | -------- | ------- | -------------------------------------------------------- |
| `driver`  | `string` | `'gd'`  | `gd` or `imagick`                                        |
| `quality` | `int`    | `82`    | Quality of lossy formats                                 |
| `step`    | `int`    | `100`   | Widths and heights round up to a multiple of this value  |
| `maxSize` | `int`    | `2600`  | The largest width or height. A larger request is refused |

See [GlideConfig API](/api/glide-config) and [Images](/guide/images#configuring-glide) for details.

### LoggerConfig — PSR-3 Logger

```php
<?php
// app/logger.config.php

use App\Logging\AppLogger;
use Studiometa\Foehn\Config\LoggerConfig;

return new LoggerConfig(logger: AppLogger::class);
```

| Property | Type                             | Default | Description                                                                                                             |
| -------- | -------------------------------- | ------- | ----------------------------------------------------------------------------------------------------------------------- |
| `logger` | `?class-string<LoggerInterface>` | `null`  | The PSR-3 logger Føhn writes its messages to, made by the container. `null` writes `[foehn] {message}` to `error_log()` |

See [LoggerConfig API](/api/logger-config) and [Error Reporting](/guide/error-reporting#logger) for details.

### ErrorsConfig — Error Logs

```php
<?php
// app/errors.config.php

use Studiometa\Foehn\Config\ErrorsConfig;

return new ErrorsConfig(recordErrors: true);
```

| Property              | Type    | Default | Description                                                                                                                                    |
| --------------------- | ------- | ------- | ---------------------------------------------------------------------------------------------------------------------------------------------- |
| `recordErrors`        | `?bool` | `null`  | Write errors to the log `wp foehn errors` reads. `null` reads `FOEHN_RECORD_ERRORS`, then records them in `local` and `development`            |
| `recordBrowserErrors` | `?bool` | `null`  | Print the browser error collector and accept its reports for `wp foehn errors --browser`. `null` is on in `local`, `development` and `staging` |

See [ErrorsConfig API](/api/errors-config) for details.

### TraceConfig — Request Traces

```php
<?php
// app/trace.staging.config.php

use Studiometa\Foehn\Config\TraceConfig;

return new TraceConfig(traceRequests: true);
```

| Property        | Type    | Default | Description                                                                                                   |
| --------------- | ------- | ------- | ------------------------------------------------------------------------------------------------------------- |
| `traceRequests` | `?bool` | `null`  | Store a trace of each front-end request for `wp foehn trace`. `null` traces them in `local` and `development` |

See [TraceConfig API](/api/trace-config) and [Request Trace](/guide/request-trace) for details.

### PrepublishChecksConfig — Accessibility Checks

```php
<?php
// app/prepublish-checks.config.php

use Studiometa\Foehn\Config\PrepublishChecksConfig;

return new PrepublishChecksConfig(blockPublication: true);
```

| Property           | Type   | Default | Description                                                                                        |
| ------------------ | ------ | ------- | -------------------------------------------------------------------------------------------------- |
| `blockPublication` | `bool` | `false` | Refuse to publish a post while the checks find an issue. `false` shows the issues as warnings only |

See [PrepublishChecksConfig API](/api/prepublish-checks-config) and [Accessibility checks before publication](/guide/block-editor#accessibility-checks-before-publication) for details.

### AllowedBlocksConfig — Allowed Blocks

```php
<?php
// app/allowed-blocks.config.php

use Studiometa\Foehn\Config\AllowedBlocksConfig;

return new AllowedBlocksConfig(
    blocks: ['core/paragraph', 'core/heading', 'acf/*'],
    postTypes: ['product' => ['acf/product-*']],
    templates: ['page-landing' => ['core/paragraph', 'acf/*', 'core/columns', 'core/column']],
);
```

| Property    | Type                          | Default | Description                                                                          |
| ----------- | ----------------------------- | ------- | ------------------------------------------------------------------------------------ |
| `blocks`    | `list<string>\|null`          | `null`  | The blocks of all posts. `null` allows all the blocks                                |
| `postTypes` | `array<string, list<string>>` | `[]`    | The blocks of each post type. Replaces `blocks`                                      |
| `templates` | `array<string, list<string>>` | `[]`    | The blocks of each page template (file without `.php`). Replaces the two other lists |

See [AllowedBlocksConfig API](/api/allowed-blocks-config) and [Allowed blocks](/guide/block-editor#allowed-blocks) for details.

### TimberConfig — Templates

Controls where Timber looks for `.twig` template files, when Twig keeps the compiled templates, and whether Timber reuses one Twig environment.

```php
<?php
// app/timber.config.php

use Studiometa\Foehn\Config\TimberConfig;

return new TimberConfig(
    templatesDir: ['views'],
);
```

| Property               | Type                 | Default         | Description                                                                                                                                                   |
| ---------------------- | -------------------- | --------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `templatesDir`         | `string[]`           | `['templates']` | Template directory names                                                                                                                                      |
| `twigCache`            | `bool\|'production'` | `'production'`  | Keep the compiled Twig templates in `wp-content/cache/foehn/twig`. `'production'` turns the cache on in production only. `wp foehn cache:clear` deletes them. |
| `shareTwigEnvironment` | `bool`               | `false`         | Build one Twig environment and reuse it for each render of the request. Timber then reads its Twig hooks only once.                                           |

See [TimberConfig API](/api/timber-config) for details.

### AcfConfig — ACF Integration

Controls how ACF fields are handled in blocks. The class comes from `studiometa/foehn-acf`, which also ships its default. Without that package, `app/acf.config.php` fails with a class-not-found error.

```php
<?php
// app/acf.config.php

use Studiometa\Foehn\Config\AcfConfig;

return new AcfConfig(
    transformFields: true,
);
```

| Property          | Type   | Default | Description                               |
| ----------------- | ------ | ------- | ----------------------------------------- |
| `transformFields` | `bool` | `true`  | Auto-convert ACF values to Timber objects |

See [AcfConfig API](/api/acf-config) for details.

### RestConfig — REST API

Controls default permissions for `#[AsRestRoute]` endpoints.

```php
<?php
// app/rest.config.php

use Studiometa\Foehn\Config\RestConfig;

return new RestConfig(
    defaultCapability: 'edit_posts',
);
```

| Property            | Type      | Default        | Description                   |
| ------------------- | --------- | -------------- | ----------------------------- |
| `defaultCapability` | `?string` | `'edit_posts'` | Default capability for routes |

See [RestConfig API](/api/rest-config) for details.

### QueryFiltersConfig — URL Query Filtering

Controls which custom taxonomies and query vars are exposed via URL parameters.

```php
<?php
// app/query-filters.config.php

use Studiometa\Foehn\Config\QueryFiltersConfig;

return new QueryFiltersConfig(
    taxonomies: [
        'genre' => ['in', 'not_in'],
        'product_cat' => ['in'],
    ],
    publicVars: [
        'posts_per_page' => [12, 24, 48],
    ],
);
```

See [Guide: Query Filters](/guide/query-filters) for details.

### PageCacheConfig — Page Cache

Controls the static page cache: when it is on, how long a page stays, and where pages are stored.

```php
<?php
// app/page-cache.config.php

use Studiometa\Foehn\Config\PageCacheConfig;

return new PageCacheConfig(enabled: true, ttl: 8 * HOUR_IN_SECONDS, environments: ['production']);
```

See [PageCacheConfig API](/api/page-cache-config) and [Guide: Page Cache](/guide/page-cache) for details.

### ProxyCacheConfig — nginx Proxy Cache Purge

Gives the directory of the nginx proxy cache zone in front of the uploads bucket. With a directory, Føhn deletes the cache file of a deleted media and of the transforms that `ImageCacheHooks` forgets. Without a directory (the default), Føhn purges nothing.

```php
<?php
// app/proxy-cache.production.config.php

use Studiometa\Foehn\Config\ProxyCacheConfig;

return new ProxyCacheConfig(directory: '/var/cache/nginx/uploads');
```

See [Guide: Purge of the nginx cache](/guide/images#purge-of-the-nginx-cache) for the nginx rules that this needs.

### DatabaseExportConfig — Database Export

Controls what `wp foehn db:export` keeps: the tables to export with or without rows, and the columns to anonymize.

```php
<?php
// app/db-export.config.php

use Studiometa\Foehn\Config\DatabaseExportConfig;

return new DatabaseExportConfig(
    structureOnlyTables: ['actionscheduler_*'],
    allowedEmailDomains: ['example.com'],
);
```

See [Guide: Database Export](/guide/database-export#declaring-your-tables) for details.

### PlacesConfig — Place Locator

Sets the post type, the map and the search of the place locator. The class comes from `studiometa/foehn-places`, which also ships its default.

```php
<?php
// app/places.config.php

use Studiometa\Foehn\Places\Config\PlacesConfig;

return new PlacesConfig(
    archiveSlug: 'venues',
    singular: 'Venue',
    plural: 'Venues',
    center: [2.35, 46.6],
    zoom: 4.5,
);
```

See [PlacesConfig API](/api/places-config) and [Place Locator](/guide/places) for all the properties.

### SearchConfig — Search

Sets where the search indexes are stored and which attributes are searched. The class comes from `studiometa/foehn-search`.

```php
<?php
// app/search.config.php

use Studiometa\Foehn\Search\Config\SearchConfig;

return new SearchConfig(searchableAttributes: ['title', 'terms', 'excerpt', 'content']);
```

See [SearchConfig API](/api/search-config) and [Search](/guide/search#configuration) for all the properties.

### TranslationConfig — Machine translation

Sets the source language, and the locale, the engine pair and the driver of each language to translate into. The class comes from `studiometa/foehn-translate`.

```php
<?php
// app/translation.config.php

use Studiometa\Foehn\Translate\Config\TranslationConfig;

return new TranslationConfig(source: 'en', languages: ['fr' => ['locale' => 'fr_FR']]);
```

See [Translate](/guide/translate#translationconfig) for all the properties.

## Override Priority

When multiple sources provide the same config:

1. **Environment config file** (`app/*.{environment}.config.php`) — highest priority
2. **Config file** (`app/*.config.php`)
3. **Package config file** — defaults an installed package ships
4. **Defaults** — built-in defaults from the config class constructor

## File Structure Example

```
theme/
├── app/
│   ├── foehn.config.php         # Debug mode, opt-in hooks, CLI namespace
│   ├── discovery.config.php     # Discovery cache
│   ├── image.config.php         # Image transformer
│   ├── logger.config.php        # PSR-3 logger
│   ├── errors.config.php        # Error logs
│   ├── trace.config.php         # Request traces
│   ├── prepublish-checks.config.php # Accessibility checks before publication
│   ├── allowed-blocks.config.php # Blocks of the editor
│   ├── timber.config.php        # Template directories
│   ├── acf.config.php           # ACF settings
│   ├── rest.config.php          # REST API defaults
│   ├── query-filters.config.php # Query filter rules
│   ├── page-cache.config.php    # Page cache
│   ├── db-export.config.php     # Database export
│   ├── glide.config.php         # Glide image transforms
│   ├── places.config.php        # Place locator (studiometa/foehn-places)
│   ├── search.config.php        # Search (studiometa/foehn-search)
│   ├── translation.config.php   # Machine translation (studiometa/foehn-translate)
│   ├── proxy-cache.production.config.php # nginx proxy cache purge
│   ├── discovery.production.config.php # Read in production only
│   ├── Hooks/
│   ├── Models/
│   └── ...
└── functions.php
```

## Related

- [API: FoehnConfig](/api/foehn-config)
- [API: DiscoveryConfig](/api/discovery-config)
- [API: ImageConfig](/api/image-config)
- [API: LoggerConfig](/api/logger-config)
- [API: ErrorsConfig](/api/errors-config)
- [API: TraceConfig](/api/trace-config)
- [API: PrepublishChecksConfig](/api/prepublish-checks-config)
- [API: AllowedBlocksConfig](/api/allowed-blocks-config)
- [API: TimberConfig](/api/timber-config)
- [API: AcfConfig](/api/acf-config)
- [API: RestConfig](/api/rest-config)
- [API: PageCacheConfig](/api/page-cache-config)
- [API: GlideConfig](/api/glide-config)
- [API: ProxyCacheConfig](/api/proxy-cache-config)
- [API: QueryFiltersConfig](/api/query-filters-config)
- [API: DatabaseExportConfig](/api/database-export-config)
- [API: PlacesConfig](/api/places-config)
- [API: SearchConfig](/api/search-config)
- [Guide: Section Rendering](/guide/section-rendering)
- [Guide: Directory Structure](/guide/theme-conventions)

## Next steps

- [Directory Structure](/guide/theme-conventions): where each class and template goes.
- [Discovery](/guide/discovery): how Føhn finds your classes.
- [Hooks](/guide/hooks): your first class with an attribute.
