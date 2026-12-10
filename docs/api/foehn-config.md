# FoehnConfig

Global configuration of Føhn: debug mode, opt-in hooks and the CLI namespace. Write it in `app/foehn.config.php`. Each other concern has its own config class and file: see [All Config Classes](#all-config-classes).

## Signature

```php
<?php

namespace Studiometa\Foehn\Config;

final readonly class FoehnConfig
{
    public function __construct(
        public bool $debug = false,
        /** @var list<class-string|object> */
        public array $hooks = [],
        public string $cliNamespace = 'app',
    );

    /** @return list<string> The class names of `hooks` */
    public function hookClasses(): array;

    /** @return list<object> The instances in `hooks` */
    public function hookInstances(): array;

    public function isDebugEnabled(): bool;
}
```

## Constructor parameters

| Parameter      | Type                         | Default | Description                                                                                                   |
| -------------- | ---------------------------- | ------- | ------------------------------------------------------------------------------------------------------------- |
| `debug`        | `bool`                       | `false` | Raise PHP notices and warnings for problems that Føhn skips. See [Debug mode](#debug)                         |
| `hooks`        | `list<class-string\|object>` | `[]`    | Opt-in hook classes to activate: a class name, or an instance with options. See [Hook options](#hook-options) |
| `cliNamespace` | `string`                     | `'app'` | The WP-CLI command the project's `#[AsCliCommand]` classes go under: `wp app <name>`                          |

## Usage

```php
<?php
// app/foehn.config.php

use Studiometa\Foehn\Config\FoehnConfig;
use Studiometa\Foehn\Hooks\Cleanup\CleanHeadTags;
use Studiometa\Foehn\Hooks\Security\SecurityHeaders;

return new FoehnConfig(
    debug: WP_DEBUG,
    hooks: [
        CleanHeadTags::class,
        SecurityHeaders::class,
    ],
);
```

The kernel reads the config files itself:

```php
Kernel::boot(__DIR__ . '/app');
```

A file for one environment, such as `foehn.local.config.php`, replaces `FoehnConfig` in that environment. It changes no other config. Keep the shared `hooks` in it:

```php
<?php
// app/foehn.local.config.php

use Studiometa\Foehn\Config\FoehnConfig;

/** @var FoehnConfig $shared */
$shared = require __DIR__ . '/foehn.config.php';

return new FoehnConfig(debug: true, hooks: $shared->hooks);
```

### Opt-in Hooks

Føhn includes built-in hook classes that you can opt into:

```php
hooks: [
    \Studiometa\Foehn\Hooks\Cleanup\CleanHeadTags::class,
    \Studiometa\Foehn\Hooks\Cleanup\DisableEmoji::class,
    \Studiometa\Foehn\Hooks\Security\SecurityHeaders::class,
],
```

These classes are not auto-discovered — they must be explicitly listed.

### Hook options {#hook-options}

An entry of `hooks` can be an instance of the class instead of its class name. The instance gives the options of the hook:

```php
use Studiometa\Foehn\Hooks\Cleanup\CleanHeadTags;
use Studiometa\Foehn\Hooks\Security\GenericLoginErrors;

hooks: [
    new CleanHeadTags(tags: CleanHeadTags::EXTENDED),
    new GenericLoginErrors(message: 'The login failed.'),
],
```

The class name gives the default options. When `HookDiscovery` registers a method of the class, the container gives the instance of the config, so the methods use its options. The discovery cache keeps the class names only, so an instance works with the production cache.

`FoehnConfig` throws an `InvalidArgumentException` for an entry that is not a class name or an object (a closure is refused too), for `hooks` that is not a list, and for an instance whose class is also in another entry. The container keeps one instance for each class.

The options of each built-in hook are in [Hook options](/guide/hooks#hook-options).

### Debug mode {#debug}

Føhn skips a feature that cannot work, and the site continues: a class that breaks the contract of its attribute, a script that `composer install` did not write, a WordPress API that does not exist yet. With `debug` off, the skip makes no noise. With `debug` on, Føhn raises a PHP notice or warning with `trigger_error()` for each skip, so a developer sees it in the debug log or on the page:

| Notice or warning                                                                               | Source                                    |
| ----------------------------------------------------------------------------------------------- | ----------------------------------------- |
| Each class that discovery skips, on each request. See [Problems](/guide/troubleshooting)        | `DiscoveryRunner`                         |
| A discovery cache that Føhn cannot write, or that names a class that does not exist             | `DiscoveryRunner`                         |
| A block editor registrar that is not found                                                      | `BlockEditorAssets`                       |
| The pre-publish checks script or the block schedule panel that `composer install` did not write | `PrepublishChecks`, `BlockSchedule`       |
| `icon()` on a WordPress with no Icons API, and a theme icon that cannot be registered           | `IconExtension`, `ThemeIcons`             |
| A Sentry or OpenTelemetry reporter whose SDK is not installed, so it reports nothing            | `SentryReporter`, `OpenTelemetryReporter` |
| A facet taxonomy of the place search that is not a taxonomy of `place`                          | `PlaceSearch` (`studiometa/foehn-places`) |

`debug` does not change what WordPress shows: `WP_DEBUG` and `WP_DEBUG_DISPLAY` do. It does not turn on the error log or the request traces: [`ErrorsConfig`](./errors-config) and [`TraceConfig`](./trace-config) do. `wp foehn inspect problems` and `wp foehn discovery:status` show the skipped classes with `debug` off too.

The default is `false`. To follow `WP_DEBUG`, write `debug: WP_DEBUG`. Keep it off in production: the warnings of each request fill the log.

### CLI Namespace

`cliNamespace` is the WP-CLI command the `#[AsCliCommand]` classes of the project go under: `wp app <name>` by default. The commands of Føhn stay under `wp foehn <name>`, and the commands of each other package go under the namespace of that package. It is one word of lowercase letters, digits, `-` and `_`, and not `foehn`: another value throws an `InvalidArgumentException`. See [Command Namespace](/guide/custom-cli-commands#command-namespace).

## All Config Classes

Each config class has its own file. The `ConfigLoader` of Føhn reads every `*.config.php` file of the app directory and binds the object that each file returns:

| Config class                                           | Config file                        | Purpose                                                    |
| ------------------------------------------------------ | ---------------------------------- | ---------------------------------------------------------- |
| `FoehnConfig`                                          | `app/foehn.config.php`             | Debug mode, opt-in hooks, CLI namespace                    |
| [`DiscoveryConfig`](./discovery-config)                | `app/discovery.config.php`         | Discovery cache strategy and path                          |
| [`TimberConfig`](./timber-config)                      | `app/timber.config.php`            | Template directories                                       |
| [`RestConfig`](./rest-config)                          | `app/rest.config.php`              | REST API permissions                                       |
| [`ImageConfig`](./image-config)                        | `app/image.config.php`             | The image transformer of `image_url()`                     |
| [`GlideConfig`](./glide-config)                        | `app/glide.config.php`             | The Glide transforms                                       |
| [`ProxyCacheConfig`](./proxy-cache-config)             | `app/proxy-cache.config.php`       | The purge of the nginx proxy cache of media and transforms |
| [`PageCacheConfig`](./page-cache-config)               | `app/page-cache.config.php`        | The static page cache                                      |
| [`QueryFiltersConfig`](./query-filters-config)         | `app/query-filters.config.php`     | The query filters of archives                              |
| [`PrepublishChecksConfig`](./prepublish-checks-config) | `app/prepublish-checks.config.php` | Whether accessibility issues block publication             |
| [`DatabaseExportConfig`](./database-export-config)     | `app/db-export.config.php`         | The tables of `wp foehn db:export`                         |
| [`LoggerConfig`](./logger-config)                      | `app/logger.config.php`            | The PSR-3 logger of the messages of Føhn                   |
| [`ErrorsConfig`](./errors-config)                      | `app/errors.config.php`            | The PHP error log and the browser error collector          |
| [`TraceConfig`](./trace-config)                        | `app/trace.config.php`             | The request traces of `wp foehn trace`                     |
| [`AcfConfig`](./acf-config)                            | `app/acf.config.php`               | ACF field transformation. Needs `studiometa/foehn-acf`     |
| [`PlacesConfig`](./places-config)                      | `app/places.config.php`            | The place locator. Needs `studiometa/foehn-places`         |
| [`SearchConfig`](./search-config)                      | `app/search.config.php`            | The search indexes. Needs `studiometa/foehn-search`        |

The file name is free: the names above are the convention. A file name can end with an environment, such as `foehn.local.config.php`. See [Configuration](/guide/configuration).

## Related

- [Kernel](./kernel)
- [Guide: Configuration](/guide/configuration)
