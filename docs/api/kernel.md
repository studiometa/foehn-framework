# Kernel

The main bootstrap class for Føhn.

## Signature

```php
<?php

namespace Studiometa\Foehn;

use Tempest\Container\Container;

final class Kernel
{
    /**
     * Boot the kernel.
     *
     * @param string $appPath Path to the app directory to scan
     */
    public static function boot(string $appPath): self;

    /**
     * Get the kernel instance.
     *
     * @throws RuntimeException If kernel not booted
     */
    public static function getInstance(): self;

    /**
     * Get the container instance.
     */
    public static function container(): Container;

    /**
     * Get a service from the container.
     *
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    public static function get(string $class): object;

    /**
     * Get the app path.
     */
    public function getAppPath(): string;

    /**
     * Check if the kernel has been booted.
     */
    public function isBooted(): bool;
}
```

## Methods

### boot()

Initialize and boot the kernel. Call this once in `functions.php`.

```php
use Studiometa\Foehn\Kernel;

Kernel::boot(__DIR__ . '/app');
```

The configuration comes from the `*.config.php` files of your app directory, one file for each config class. The kernel registers a default instance of each config first, so a project writes only the files it needs:

```php
<?php
// app/foehn.config.php
use Studiometa\Foehn\Config\FoehnConfig;

return new FoehnConfig(
    hooks: [
        \Studiometa\Foehn\Hooks\Cleanup\DisableEmoji::class,
        \Studiometa\Foehn\Hooks\Security\SecurityHeaders::class,
    ],
);
```

```php
<?php
// app/discovery.config.php
use Studiometa\Foehn\Config\DiscoveryConfig;
use Tempest\Discovery\DiscoveryCacheStrategy;

return new DiscoveryConfig(cacheStrategy: DiscoveryCacheStrategy::FULL);
```

A class gets each config from the container: inject `DiscoveryConfig`, `ErrorsConfig` or the config it reads. See [FoehnConfig](./foehn-config), [Configuration](/guide/configuration), [Discovery Cache](/guide/discovery-cache), and [Built-in Hooks](/guide/hooks#built-in-hooks) for details.

### Registered Services

The kernel registers these services as singletons. Inject the interface, not the implementation:

| Service                   | Implementation                                                 | Description                                                                      |
| ------------------------- | -------------------------------------------------------------- | -------------------------------------------------------------------------------- |
| `CacheInterface`          | `TransientCache`                                               | PSR-16 cache on WordPress transients. See [CacheInterface](./cache-interface)    |
| `ViewEngineInterface`     | `TimberViewEngine`                                             | Twig template rendering. See [ViewEngineInterface](./view-engine-interface)      |
| `Psr\Log\LoggerInterface` | The class of `LoggerConfig::$logger`, or `ErrorLogLogger`      | The PSR-3 logger of Føhn and of the project. See [LoggerConfig](./logger-config) |
| `ImageTransformer`        | The class of `ImageConfig::$transformer`, or `NullTransformer` | Image URLs with a transform. See [ImageTransformer](./image-transformer)         |
| `JobDispatcher`           | `ActionSchedulerJobDispatcher`                                 | Dispatch of `#[AsJob]` jobs. See [JobDispatcher](./job-dispatcher)               |
| `ContextProviderRegistry` | —                                                              | Context provider management                                                      |
| `DiscoveryRunner`         | —                                                              | Discovery orchestration. See [DiscoveryRunner](./discovery-runner)               |
| `SectionRequest`          | —                                                              | Current section selection                                                        |
| `SectionCollector`        | —                                                              | Page-local section declarations                                                  |
| `SectionRenderer`         | —                                                              | Atomic section HTML rendering                                                    |

The kernel does not register `AcfBlockRenderer`. The container makes it when `studiometa/foehn-acf` asks for it.

### getInstance()

Get the singleton kernel instance.

```php
$kernel = Kernel::getInstance();
$appPath = $kernel->getAppPath();
```

### container()

Access the Tempest DI container.

```php
$container = Kernel::container();
$container->singleton(MyService::class, fn() => new MyService());
```

### get()

Retrieve a service from the container.

```php
$viewEngine = Kernel::get(ViewEngineInterface::class);
$myService = Kernel::get(MyService::class);
```

## Lifecycle Hooks

The kernel hooks into WordPress lifecycle:

1. **`after_setup_theme`** — Early discoveries (theme setup)
2. **`init`** — Main discoveries (post types, taxonomies, blocks)
3. **`wp_loaded`** — Late discoveries (REST routes, templates)

## Usage

### Basic Setup

```php
<?php
// functions.php

require_once __DIR__ . '/vendor/autoload.php';

use Studiometa\Foehn\Kernel;

Kernel::boot(__DIR__ . '/app');
```

### Accessing Services

```php
// In any class with DI
public function __construct(
    private readonly ViewEngineInterface $view,
) {}

// Or manually
$view = Kernel::get(ViewEngineInterface::class);
```

### Registering Custom Services

```php
// In a hook or early in bootstrap
use Studiometa\Foehn\Kernel;

add_action('after_setup_theme', function () {
    $container = Kernel::container();

    $container->singleton(MyService::class, function () {
        return new MyService(
            apiKey: defined('MY_API_KEY') ? MY_API_KEY : '',
        );
    });
}, 0);
```

## Related

- [Guide: Getting Started](/guide/getting-started)
- [Guide: Installation](/guide/installation)
- [Guide: Discovery Cache](/guide/discovery-cache)
- [Helpers](./helpers)
