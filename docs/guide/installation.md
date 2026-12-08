# Manual Installation

This guide covers installing Føhn manually into an existing theme. For new projects, we recommend using the [Starter Theme](./starter-theme.md) instead.

## Requirements

- PHP 8.5 or higher
- WordPress 6.4 or higher
- Composer

## Install via Composer

```bash
composer require "nette/php-generator:4.2.3 as 4.2.1" studiometa/foehn
```

::: warning Why the `nette/php-generator` alias
Every release of `tempest/generation` requires `nette/php-generator` at exactly `4.2.1`, a version that is no longer on Packagist ([tempestphp/tempest-framework#2313](https://github.com/tempestphp/tempest-framework/issues/2313)). The alias installs `4.2.3` in its place. Composer reads it only from your project's root `composer.json`, which is why Føhn cannot carry it for you; the starter theme already has it. Once Tempest releases a fix, `composer require studiometa/foehn` alone is enough again.
:::

## Theme Setup

### 1. Create the app directory

Create an `app/` directory in your theme for your classes:

```
your-theme/
├── app/
│   ├── Blocks/
│   ├── ContextProviders/
│   ├── Controllers/
│   ├── Hooks/
│   ├── Models/
│   └── Taxonomies/
├── templates/
├── functions.php
└── style.css
```

### 2. Configure Composer autoload

Add PSR-4 autoloading for your app namespace in `composer.json`:

```json
{
  "autoload": {
    "psr-4": {
      "App\\": "app/"
    }
  }
}
```

Then run:

```bash
composer dump-autoload
```

### 3. Boot the kernel

In your `functions.php`, boot the Føhn kernel:

```php
<?php
// functions.php

require_once __DIR__ . '/vendor/autoload.php';

use Studiometa\Foehn\Kernel;

// Boot with the path to your app directory
Kernel::boot(__DIR__ . '/app');
```

That's it! Føhn will now auto-discover all your attributed classes.

## Directory Structure

A typical Føhn theme structure:

```
your-theme/
├── app/
│   ├── Blocks/           # Block classes (ACF and native)
│   │   ├── Hero/
│   │   │   ├── HeroBlock.php
│   │   │   └── hero.twig
│   │   └── Counter/
│   │       ├── CounterBlock.php
│   │       └── counter.twig
│   ├── ContextProviders/ # Context providers
│   │   └── GlobalContextProvider.php
│   ├── Controllers/      # Template controllers
│   │   └── SingleController.php
│   ├── Hooks/            # Hook handlers
│   │   └── ThemeHooks.php
│   ├── Models/           # Custom post types
│   │   └── Product.php
│   ├── Rest/             # REST API endpoints
│   │   └── ProductsApi.php
│   └── Taxonomies/       # Custom taxonomies
│       └── ProductCategory.php
├── templates/            # Twig templates
│   ├── layouts/
│   ├── pages/
│   ├── components/
│   ├── blocks/
│   └── patterns/
├── functions.php
├── composer.json
└── style.css
```

## Configuration Options

Føhn reads its configuration from the `*.config.php` files of the app directory, one file for each config class. `Kernel::boot()` takes the app path only. See [Configuration](/guide/configuration).

```php
<?php
// app/foehn.config.php

use Studiometa\Foehn\Config\FoehnConfig;

return new FoehnConfig(debug: WP_DEBUG);
```

```php
<?php
// app/discovery.config.php

use Studiometa\Foehn\Config\DiscoveryConfig;
use Tempest\Discovery\DiscoveryCacheStrategy;

return new DiscoveryConfig(cacheStrategy: DiscoveryCacheStrategy::FULL);
```

### Debug Mode

When `debug` is enabled, Føhn will log discovery failures (e.g., classes that cannot be reflected) via `trigger_error()` with `E_USER_WARNING`. This helps identify misconfigured classes during development.

The default is `false`: write `debug: WP_DEBUG` in `foehn.config.php` to follow the constant.

For production deployments, enable the discovery cache in `discovery.config.php` and generate it after deployment:

```bash
wp foehn discovery:generate
```

See [Discovery Cache](/guide/discovery-cache) for more details.

## Using with Timber

Føhn is designed to work seamlessly with Timber. It automatically:

- Registers your post type classes in Timber's classmap
- Integrates context providers with Timber's context
- Uses Twig for block and pattern templates

## Using with ACF

ACF blocks, field groups and options pages come from the separate `studiometa/foehn-acf` package. It requires the exact same version as `studiometa/foehn`, and it installs `stoutlogic/acf-builder`:

```bash
composer require studiometa/foehn-acf:<version of studiometa/foehn>
```

ACF Pro is a WordPress plugin, not a Composer dependency: install it too. The commands of the package run as `wp foehn-acf <name>`, for example `wp foehn-acf make:acf-block`. See [ACF Blocks](/guide/acf-blocks).

## Verify Installation

Create a simple hook to verify everything works:

```php
<?php
// app/Hooks/TestHooks.php

namespace App\Hooks;

use Studiometa\Foehn\Attributes\AsAction;

final class TestHooks
{
    #[AsAction('init')]
    public function testInit(): void
    {
        error_log('Føhn is working!');
    }
}
```

Check your `debug.log` after loading any page. If you see the message, you're all set!

## Update Føhn

Read the `**Breaking:**` entries of the [changelog](https://github.com/studiometa/foehn-framework/blob/main/CHANGELOG.md) for each version between yours and the new one. Føhn ships one [Rector](https://getrector.com) config, `vendor/studiometa/foehn/rector/upgrade.php`, that applies the mechanical part of these changes. Each breaking entry says whether `rector/upgrade.php` applies it.

Install Rector in the project once. Then run the config once after `composer update`:

```bash
composer require --dev rector/rector
vendor/bin/rector process --config=vendor/studiometa/foehn/rector/upgrade.php theme/
```

You do not give your old version. The config includes the set of each release, and a set changes only code from before its release. A second run changes nothing. Add `--dry-run` to see the changes first.

The sets import names: the first run also replaces the fully qualified class names of the project with `use` statements. Make the other breaking changes by hand, as their changelog entries say.
