# API Reference

This section documents all attributes, interfaces, and core classes in Føhn.

## Attributes

Attributes are PHP 8 annotations that enable auto-discovery and registration of WordPress components.

### Hooks

| Attribute                          | Description                      |
| ---------------------------------- | -------------------------------- |
| [`#[AsAction]`](./as-action)       | Register a WordPress action hook |
| [`#[AsFilter]`](./as-filter)       | Register a WordPress filter hook |
| [`#[AsShortcode]`](./as-shortcode) | Register a shortcode handler     |

### Content Types

| Attribute                               | Description                                |
| --------------------------------------- | ------------------------------------------ |
| [`#[AsPostType]`](./as-post-type)       | Register a custom post type                |
| [`#[AsPostMeta]`](./as-post-meta)       | Register a meta key, with a REST schema    |
| [`#[AsTaxonomy]`](./as-taxonomy)        | Register a custom taxonomy                 |
| [`#[AsMenu]`](./as-menu)                | Register a navigation menu location        |
| [`#[AsTimberModel]`](./as-timber-model) | Map Timber class without type registration |

### Media

| Attribute                           | Description                  |
| ----------------------------------- | ---------------------------- |
| [`#[AsImageSize]`](./as-image-size) | Register a custom image size |

### Views

| Attribute                                             | Description                                        |
| ----------------------------------------------------- | -------------------------------------------------- |
| [`#[AsContextProvider]`](./as-context-provider)       | Add data to specific templates                     |
| [`#[AsTemplateController]`](./as-template-controller) | Handle template rendering                          |
| [`#[AsJsonLd]`](./as-json-ld)                         | Add schema.org JSON-LD to the pages of a post type |

### Twig

| Attribute                                   | Description               |
| ------------------------------------------- | ------------------------- |
| [`#[AsTwigExtension]`](./as-twig-extension) | Register a Twig extension |

### Blocks

| Attribute                                    | Description                       |
| -------------------------------------------- | --------------------------------- |
| [`#[AsBlock]`](./as-block)                   | Register a native Gutenberg block |
| [`#[AsAcfBlock]`](./as-acf-block)            | Register an ACF block             |
| [`#[AsAcfFieldGroup]`](./as-acf-field-group) | Register an ACF field group       |
| [`#[AsBlockPattern]`](./as-block-pattern)    | Register a block pattern          |
| [`#[AsBlockCategory]`](./as-block-category)  | Register a block category         |
| [`#[AsBlockBinding]`](./as-block-binding)    | Register a block bindings source  |

### ACF

| Attribute                                      | Description                  |
| ---------------------------------------------- | ---------------------------- |
| [`#[AsAcfOptionsPage]`](./as-acf-options-page) | Register an ACF options page |

### Settings

| Attribute                                           | Description                                    |
| --------------------------------------------------- | ---------------------------------------------- |
| [`#[AsSettingsPage]`](./as-settings-page)           | An admin page on the WordPress Settings API    |
| [`#[AsCustomizerSection]`](./as-customizer-section) | A section with native fields in the Customizer |

### Jobs & Content

| Attribute                    | Description                                                                      |
| ---------------------------- | -------------------------------------------------------------------------------- |
| [`#[AsCron]`](./as-cron)     | A recurring job on an interval or a cron expression, run by Action Scheduler     |
| [`#[AsJob]`](./as-job)       | The handler of a job queued with `dispatch()`                                    |
| [`#[AsSeeder]`](./as-seeder) | Sample content that `wp foehn seed` writes (`SeederInterface`, `Upsert::post()`) |

### API & CLI

| Attribute                               | Description                            |
| --------------------------------------- | -------------------------------------- |
| [`#[AsRestRoute]`](./as-rest-route)     | Register a REST API endpoint           |
| [`#[AsRewriteRule]`](./as-rewrite-rule) | Register a rewrite rule, and answer it |
| [`#[AsCliCommand]`](./as-cli-command)   | Register a WP-CLI command              |

## Interfaces

Interfaces define contracts for classes used with specific attributes.

| Interface                                                              | Used with                        |
| ---------------------------------------------------------------------- | -------------------------------- |
| [`BlockInterface`](./block-interface)                                  | `#[AsBlock]`                     |
| [`InteractiveBlockInterface`](./interactive-block-interface)           | `#[AsBlock]` with interactivity  |
| [`AcfBlockInterface`](./acf-block-interface)                           | `#[AsAcfBlock]`                  |
| [`AcfFieldGroupInterface`](./acf-field-group-interface)                | `#[AsAcfFieldGroup]`             |
| [`AcfOptionsPageInterface`](./acf-options-page-interface)              | `#[AsAcfOptionsPage]` (optional) |
| [`SeederInterface`](./as-seeder)                                       | `#[AsSeeder]`                    |
| [`ContextProviderInterface`](./context-provider-interface)             | `#[AsContextProvider]`           |
| [`TemplateControllerInterface`](./template-controller-interface)       | `#[AsTemplateController]`        |
| [`JsonLdProviderInterface`](./json-ld-provider-interface)              | `#[AsJsonLd]`                    |
| [`RewriteHandlerInterface`](./as-rewrite-rule#rewritehandlerinterface) | `#[AsRewriteRule]` (optional)    |
| [`BlockPatternInterface`](./block-pattern-interface)                   | `#[AsBlockPattern]` (optional)   |

## Configuration

| Config Class                                                           | Config File                        | Description                                       |
| ---------------------------------------------------------------------- | ---------------------------------- | ------------------------------------------------- |
| [`FoehnConfig`](./foehn-config)                                        | `app/foehn.config.php`             | Debug mode, opt-in hooks, CLI namespace           |
| [`DiscoveryConfig`](./discovery-config)                                | `app/discovery.config.php`         | Discovery cache strategy and path                 |
| [`ImageConfig`](./image-config)                                        | `app/image.config.php`             | The image transformer of `image_url()`            |
| [`LoggerConfig`](./logger-config)                                      | `app/logger.config.php`            | The PSR-3 logger of the messages of Føhn          |
| [`ErrorsConfig`](./errors-config)                                      | `app/errors.config.php`            | PHP error log and browser error collector         |
| [`TraceConfig`](./trace-config)                                        | `app/trace.config.php`             | Request traces of `wp foehn trace`                |
| [`PrepublishChecksConfig`](./prepublish-checks-config)                 | `app/prepublish-checks.config.php` | Whether accessibility issues block publication    |
| [`TimberConfig`](./timber-config)                                      | `app/timber.config.php`            | Template directories                              |
| [`AcfConfig`](./acf-config)                                            | `app/acf.config.php`               | ACF field transformation (`studiometa/foehn-acf`) |
| [`RestConfig`](./rest-config)                                          | `app/rest.config.php`              | REST API permissions                              |
| [`PageCacheConfig`](./page-cache-config)                               | `app/page-cache.config.php`        | Full-page cache                                   |
| [`GlideConfig`](./glide-config)                                        | `app/glide.config.php`             | Glide image driver: library, quality, size grid   |
| [`QueryFiltersConfig`](/guide/query-filters#queryfiltersconfig)        | `app/query-filters.config.php`     | Query filters of archive pages                    |
| [`DatabaseExportConfig`](/guide/database-export#declaring-your-tables) | `app/db-export.config.php`         | Tables and rules of `wp foehn db:export`          |

See [Configuration](/guide/configuration) for how Føhn loads these files.

## Discovery

| Class                                            | Description                      |
| ------------------------------------------------ | -------------------------------- |
| [`DiscoveryRunner`](./discovery-runner)          | Orchestrates discovery lifecycle |
| [`#[AsDiscovery]`](./as-discovery)               | Declares a discovery's phase     |
| [`ViewEngineInterface`](./view-engine-interface) | View rendering abstraction       |

## Core

| Class                                   | Description                |
| --------------------------------------- | -------------------------- |
| [`Kernel`](./kernel)                    | Main bootstrap class       |
| [`Helpers`](./helpers)                  | Global helper functions    |
| [`CacheInterface`](./cache-interface)   | Injectable PSR-16 cache    |
| [`ViteManifest`](./vite-manifest)       | Vite asset manifest helper |
| [`WebpackManifest`](./webpack-manifest) | Asset manifest helper      |

## DTOs & Traits

| Class / Trait                            | Description                          |
| ---------------------------------------- | ------------------------------------ |
| [`Arrayable`](./arrayable)               | Interface for DTO → array conversion |
| [`HasToArray`](./has-to-array)           | Reflection-based `toArray()` trait   |
| [`LinkData`](./data-dtos#linkdata)       | DTO for link/button fields           |
| [`ImageData`](./data-dtos#imagedata)     | DTO for image/attachment fields      |
| [`SpacingData`](./data-dtos#spacingdata) | DTO for spacing fields               |

## Query

| Class                                      | Description                   |
| ------------------------------------------ | ----------------------------- |
| [`PostQueryBuilder`](./post-query-builder) | Fluent post query builder     |
| [`QueriesPostType`](./queries-post-type)   | Trait for model query methods |
