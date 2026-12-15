# API Reference

These pages give the attributes, contracts, config classes and core classes of Føhn: each parameter, its type and its default. The [guides](/guide/getting-started) explain when and why to use them.

## Attributes

An attribute on a class tells discovery what the class declares. Discovery registers it with WordPress on the right hook. See [Discovery](/guide/discovery).

### Hooks

| Attribute                          | Description                      |
| ---------------------------------- | -------------------------------- |
| [`#[AsAction]`](./as-action)       | Register a WordPress action hook |
| [`#[AsFilter]`](./as-filter)       | Register a WordPress filter hook |
| [`#[AsShortcode]`](./as-shortcode) | Register a shortcode handler     |

### Content types

| Attribute                               | Description                                   |
| --------------------------------------- | --------------------------------------------- |
| [`#[AsPostType]`](./as-post-type)       | Register a custom post type                   |
| [`#[AsPostMeta]`](./as-post-meta)       | Register a meta key, with a REST schema       |
| [`#[AsAdminColumn]`](./as-admin-column) | Add a column to the admin list of a post type |
| [`#[AsAdminFilter]`](./as-admin-filter) | Add a dropdown that filters the admin list    |
| [`#[AsTaxonomy]`](./as-taxonomy)        | Register a custom taxonomy                    |
| [`#[AsMenu]`](./as-menu)                | Register a navigation menu location           |
| [`#[AsTimberModel]`](./as-timber-model) | Map Timber class without type registration    |
| [`#[AsImageSize]`](./as-image-size)     | Register a custom image size                  |

### Views

| Attribute                                             | Description                                        |
| ----------------------------------------------------- | -------------------------------------------------- |
| [`#[AsContextProvider]`](./as-context-provider)       | Add data to specific templates                     |
| [`#[AsTemplateController]`](./as-template-controller) | Handle template rendering                          |
| [`#[AsTwigExtension]`](./as-twig-extension)           | Register a Twig extension                          |
| [`#[AsJsonLd]`](./as-json-ld)                         | Add schema.org JSON-LD to the pages of a post type |

### Blocks

| Attribute                                     | Description                       |
| --------------------------------------------- | --------------------------------- |
| [`#[AsBlock]`](./as-block)                    | Register a native Gutenberg block |
| [`#[AsBlockPattern]`](./as-block-pattern)     | Register a block pattern          |
| [`#[AsBlockCategory]`](./as-block-category)   | Register a block category         |
| [`#[AsBlockBinding]`](./as-block-binding)     | Register a block bindings source  |
| [`#[AsBlockStyle]`](./as-block-style)         | Register a block style            |
| [`#[AsBlockVariation]`](./as-block-variation) | Register a block variation        |

### Settings

| Attribute                                           | Description                                    |
| --------------------------------------------------- | ---------------------------------------------- |
| [`#[AsSettingsPage]`](./as-settings-page)           | An admin page on the WordPress Settings API    |
| [`#[AsCustomizerSection]`](./as-customizer-section) | A section with native fields in the Customizer |

### Routes and commands

| Attribute                               | Description                                                         |
| --------------------------------------- | ------------------------------------------------------------------- |
| [`#[AsRestRoute]`](./as-rest-route)     | Register a REST API endpoint                                        |
| [`#[AsRewriteRule]`](./as-rewrite-rule) | Register a rewrite rule, and answer it                              |
| [`#[AsCliCommand]`](./as-cli-command)   | Register a WP-CLI command                                           |
| [`#[AsAbility]`](./as-ability)          | Register an ability that AI agents, the REST API and WP-CLI can run |

### Jobs and content

| Attribute                    | Description                                                                      |
| ---------------------------- | -------------------------------------------------------------------------------- |
| [`#[AsCron]`](./as-cron)     | A recurring job on an interval or a cron expression, run by Action Scheduler     |
| [`#[AsJob]`](./as-job)       | The handler of a job queued with `dispatch()`                                    |
| [`#[AsSeeder]`](./as-seeder) | Sample content that `wp foehn seed` writes (`SeederInterface`, `Upsert::post()`) |

### Discovery

| Attribute                          | Description                  |
| ---------------------------------- | ---------------------------- |
| [`#[AsDiscovery]`](./as-discovery) | Declares a discovery's phase |

### Packages

| Attribute                                      | Package                   | Description                                      |
| ---------------------------------------------- | ------------------------- | ------------------------------------------------ |
| [`#[AsAcfBlock]`](./as-acf-block)              | `studiometa/foehn-acf`    | Register an ACF block                            |
| [`#[AsAcfFieldGroup]`](./as-acf-field-group)   | `studiometa/foehn-acf`    | Register an ACF field group                      |
| [`#[AsAcfLayout]`](./as-acf-layout)            | `studiometa/foehn-acf`    | Register a layout of ACF flexible content fields |
| [`#[AsAcfOptionsPage]`](./as-acf-options-page) | `studiometa/foehn-acf`    | Register an ACF options page                     |
| [`#[AsSearchDocument]`](./as-search-document)  | `studiometa/foehn-search` | Make a post type searchable                      |

## Contracts

A contract is an interface. Some go with an attribute. The others have no attribute: discovery finds the classes that implement them, or the container gives the implementation.

### Content

| Interface                                        | Used with                                                |
| ------------------------------------------------ | -------------------------------------------------------- |
| [`ConfiguresPostType`](./configures-post-type)   | `#[AsPostType]` (optional): change the post type builder |
| [`ConfiguresTaxonomy`](./configures-taxonomy)    | `#[AsTaxonomy]` (optional): change the taxonomy builder  |
| [`SeederInterface`](./as-seeder#seederinterface) | `#[AsSeeder]`                                            |
| [`MigratesUp`](./migrates-up)                    | No attribute: a migration that `wp foehn migrate` runs   |
| [`Multilingual`](./multilingual)                 | No attribute: the adapter of a multilingual plugin       |

### Views

| Interface                                                        | Used with                                          |
| ---------------------------------------------------------------- | -------------------------------------------------- |
| [`ContextProviderInterface`](./context-provider-interface)       | `#[AsContextProvider]`                             |
| [`TemplateControllerInterface`](./template-controller-interface) | `#[AsTemplateController]`                          |
| [`JsonLdProviderInterface`](./json-ld-provider-interface)        | `#[AsJsonLd]`                                      |
| [`ViewEngineInterface`](./view-engine-interface)                 | No attribute: the view engine from the container   |
| [`Arrayable`](./arrayable)                                       | No attribute: a DTO that a template reads as array |

### Blocks

| Interface                                                           | Used with                       |
| ------------------------------------------------------------------- | ------------------------------- |
| [`BlockInterface`](./block-interface)                               | `#[AsBlock]`                    |
| [`InteractiveBlockInterface`](./interactive-block-interface)        | `#[AsBlock]` with interactivity |
| [`BlockPatternInterface`](./block-pattern-interface)                | `#[AsBlockPattern]` (optional)  |
| [`BlockBindingInterface`](./as-block-binding#blockbindinginterface) | `#[AsBlockBinding]`             |

### Routes, settings and commands

| Interface                                                              | Used with                                                                 |
| ---------------------------------------------------------------------- | ------------------------------------------------------------------------- |
| [`RewriteHandlerInterface`](./as-rewrite-rule#rewritehandlerinterface) | `#[AsRewriteRule]` (optional)                                             |
| [`SettingsInterface`](./as-settings-page#settingsinterface)            | `#[AsSettingsPage]`, `#[AsCustomizerSection]`                             |
| `CliCommandInterface`                                                  | `#[AsCliCommand]`. See [`#[AsCliCommand]`](./as-cli-command#requirements) |

### Infrastructure

| Interface                                 | Used with                                         |
| ----------------------------------------- | ------------------------------------------------- |
| [`CacheInterface`](./cache-interface)     | No attribute: the PSR-16 cache from the container |
| [`ImageTransformer`](./image-transformer) | No attribute: the image driver of `ImageConfig`   |
| [`JobDispatcher`](./job-dispatcher)       | No attribute: the dispatcher of `#[AsJob]` jobs   |

### Error reporting

| Interface                                   | Used with                                                |
| ------------------------------------------- | -------------------------------------------------------- |
| [`ExceptionReporter`](./exception-reporter) | No attribute: discovery finds each reporter              |
| [`ProvidesContext`](./provides-context)     | No attribute: an exception that gives its own context    |
| [`TracesJobs`](./traces-jobs)               | No attribute: a reporter that also traces jobs and crons |

### Packages

| Interface                                                 | Package                   | Used with                        |
| --------------------------------------------------------- | ------------------------- | -------------------------------- |
| [`AcfBlockInterface`](./acf-block-interface)              | `studiometa/foehn-acf`    | `#[AsAcfBlock]`                  |
| [`AcfFieldGroupInterface`](./acf-field-group-interface)   | `studiometa/foehn-acf`    | `#[AsAcfFieldGroup]`             |
| [`AcfLayoutInterface`](./acf-layout-interface)            | `studiometa/foehn-acf`    | `#[AsAcfLayout]`                 |
| [`AcfOptionsPageInterface`](./acf-options-page-interface) | `studiometa/foehn-acf`    | `#[AsAcfOptionsPage]` (optional) |
| [`SearchDocumentInterface`](./search-document-interface)  | `studiometa/foehn-search` | `#[AsSearchDocument]`            |

## Configuration

Each config class has its own `*.config.php` file in the app directory. See [Configuration](/guide/configuration) for how Føhn loads these files.

| Config class                                           | Config file                        | Description                                              |
| ------------------------------------------------------ | ---------------------------------- | -------------------------------------------------------- |
| [`FoehnConfig`](./foehn-config)                        | `app/foehn.config.php`             | Debug mode, opt-in hooks, CLI namespace                  |
| [`DiscoveryConfig`](./discovery-config)                | `app/discovery.config.php`         | Discovery cache strategy and path                        |
| [`TimberConfig`](./timber-config)                      | `app/timber.config.php`            | Template directories                                     |
| [`RestConfig`](./rest-config)                          | `app/rest.config.php`              | REST API permissions                                     |
| [`ImageConfig`](./image-config)                        | `app/image.config.php`             | The image transformer of `image_url()`                   |
| [`GlideConfig`](./glide-config)                        | `app/glide.config.php`             | Glide image driver: library, quality, size grid          |
| [`ProxyCacheConfig`](./proxy-cache-config)             | `app/proxy-cache.config.php`       | Purge of the nginx proxy cache of media                  |
| [`PageCacheConfig`](./page-cache-config)               | `app/page-cache.config.php`        | Static page cache                                        |
| [`QueryFiltersConfig`](./query-filters-config)         | `app/query-filters.config.php`     | Query filters of archive pages                           |
| [`PrepublishChecksConfig`](./prepublish-checks-config) | `app/prepublish-checks.config.php` | Whether accessibility issues block publication           |
| [`AllowedBlocksConfig`](./allowed-blocks-config)       | `app/allowed-blocks.config.php`    | The blocks of the editor, by post type and page template |
| [`DatabaseExportConfig`](./database-export-config)     | `app/db-export.config.php`         | Tables and rules of `wp foehn db:export`                 |
| [`LoggerConfig`](./logger-config)                      | `app/logger.config.php`            | The PSR-3 logger of the messages of Føhn                 |
| [`ErrorsConfig`](./errors-config)                      | `app/errors.config.php`            | PHP error log and browser error collector                |
| [`TraceConfig`](./trace-config)                        | `app/trace.config.php`             | Request traces of `wp foehn trace`                       |
| [`AcfConfig`](./acf-config)                            | `app/acf.config.php`               | ACF field transformation (`studiometa/foehn-acf`)        |
| [`PlacesConfig`](./places-config)                      | `app/places.config.php`            | Place locator (`studiometa/foehn-places`)                |
| [`SearchConfig`](./search-config)                      | `app/search.config.php`            | Search indexes (`studiometa/foehn-search`)               |

## Core

| Class                                   | Description                      |
| --------------------------------------- | -------------------------------- |
| [`Kernel`](./kernel)                    | Main bootstrap class             |
| [`DiscoveryRunner`](./discovery-runner) | Runs each discovery in its phase |
| [`Helpers`](./helpers)                  | Global helper functions          |
| [`ViteManifest`](./vite-manifest)       | Vite asset manifest helper       |
| [`WebpackManifest`](./webpack-manifest) | Asset manifest helper            |

## DTOs and traits

| Class / Trait                            | Description                        |
| ---------------------------------------- | ---------------------------------- |
| [`HasToArray`](./has-to-array)           | Reflection-based `toArray()` trait |
| [`LinkData`](./data-dtos#linkdata)       | DTO for link/button fields         |
| [`ImageData`](./data-dtos#imagedata)     | DTO for image/attachment fields    |
| [`SpacingData`](./data-dtos#spacingdata) | DTO for spacing fields             |

## Query

| Class                                      | Description                   |
| ------------------------------------------ | ----------------------------- |
| [`PostQueryBuilder`](./post-query-builder) | Fluent post query builder     |
| [`QueriesPostType`](./queries-post-type)   | Trait for model query methods |
