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
        /** @var list<class-string> */
        public array $hooks = [],
        public string $cliNamespace = 'app',
    );

    public function isDebugEnabled(): bool;
}
```

## Properties

| Property       | Type             | Default | Description                                                                                                                                      |
| -------------- | ---------------- | ------- | ------------------------------------------------------------------------------------------------------------------------------------------------ |
| `debug`        | `bool`           | `false` | Raise PHP warnings: each class discovery skips, a discovery cache it cannot write, a missing block editor registrar or pre-publish checks script |
| `hooks`        | `class-string[]` | `[]`    | Opt-in hook classes to activate                                                                                                                  |
| `cliNamespace` | `string`         | `'app'` | The WP-CLI command the project's `#[AsCliCommand]` classes go under: `wp app <name>`                                                             |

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

### Debug Mode

When enabled, discovery failures (reflection errors, missing classes) are logged via `trigger_error()`. The default is `false`. To follow `WP_DEBUG`, write `debug: WP_DEBUG`.

### CLI Namespace

`cliNamespace` is the WP-CLI command the `#[AsCliCommand]` classes of the project go under: `wp app <name>` by default. The commands of Føhn stay under `wp foehn <name>`, and the commands of each other package go under the namespace of that package. It is one word of lowercase letters, digits, `-` and `_`, and not `foehn`: another value throws an `InvalidArgumentException`. See [Command Namespace](/guide/custom-cli-commands#command-namespace).

## All Config Classes

All Føhn config classes follow the same pattern — discoverable via `*.config.php` files:

| Config Class                                           | Config file                        | Purpose                                                         |
| ------------------------------------------------------ | ---------------------------------- | --------------------------------------------------------------- |
| `FoehnConfig`                                          | `app/foehn.config.php`             | Debug mode, opt-in hooks, CLI namespace                         |
| [`DiscoveryConfig`](./discovery-config)                | `app/discovery.config.php`         | Discovery cache strategy and path                               |
| [`ImageConfig`](./image-config)                        | `app/image.config.php`             | The image transformer of `image_url()`                          |
| [`LoggerConfig`](./logger-config)                      | `app/logger.config.php`            | The PSR-3 logger of the messages of Føhn                        |
| [`ErrorsConfig`](./errors-config)                      | `app/errors.config.php`            | The PHP error log and the browser error collector               |
| [`TraceConfig`](./trace-config)                        | `app/trace.config.php`             | The request traces of `wp foehn trace`                          |
| [`PrepublishChecksConfig`](./prepublish-checks-config) | `app/prepublish-checks.config.php` | Whether accessibility issues block publication                  |
| `TimberConfig`                                         | `app/timber.config.php`            | Template directories                                            |
| `AcfConfig`                                            | `app/acf.config.php`               | ACF field transformation. Needs `studiometa/foehn-acf`          |
| `RestConfig`                                           | `app/rest.config.php`              | REST API permissions                                            |
| `QueryFiltersConfig`                                   | `app/query-filters.config.php`     | [Query filters](/guide/query-filters#queryfiltersconfig)        |
| `PageCacheConfig`                                      | `app/page-cache.config.php`        | [Page cache](./page-cache-config)                               |
| `DatabaseExportConfig`                                 | `app/db-export.config.php`         | [Database export](/guide/database-export#declaring-your-tables) |
| `GlideConfig`                                          | `app/glide.config.php`             | [Image transforms](/guide/images)                               |

The file name is free: Føhn loads every `*.config.php` file of the app directory and binds each object it returns. The names above are the convention.

## Related

- [Kernel](./kernel)
- [Guide: Configuration](/guide/configuration)
