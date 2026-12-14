# TimberConfig

Configuration class for Timber/Twig integration.

## Signature

```php
<?php

namespace Studiometa\Foehn\Config;

final readonly class TimberConfig
{
    public const string TWIG_CACHE_IN_PRODUCTION = 'production';

    /**
     * @param string[] $templatesDir Timber templates directory names
     * @param bool|'production' $twigCache Keep the compiled Twig templates
     * @param bool $shareTwigEnvironment Reuse one Twig environment for each render
     */
    public function __construct(
        public array $templatesDir = ['templates'],
        public bool|string $twigCache = self::TWIG_CACHE_IN_PRODUCTION,
        public bool $shareTwigEnvironment = false,
    );

    public function cachesTwig(): bool;
}
```

## Properties

| Property               | Type                 | Default         | Description                                                                                                                      |
| ---------------------- | -------------------- | --------------- | -------------------------------------------------------------------------------------------------------------------------------- |
| `templatesDir`         | `string[]`           | `['templates']` | Timber templates directory names                                                                                                 |
| `twigCache`            | `bool\|'production'` | `'production'`  | Keep the compiled Twig templates in `wp-content/cache/foehn/twig`. `'production'` turns the cache on in production only.         |
| `shareTwigEnvironment` | `bool`               | `false`         | Build one Twig environment and reuse it for each render of the request. See [Shared Twig environment](#shared-twig-environment). |

## Methods

| Method         | Returns | Description                                                                                                        |
| -------------- | ------- | ------------------------------------------------------------------------------------------------------------------ |
| `cachesTwig()` | `bool`  | Whether Twig keeps the compiled templates in this environment. `twigCache`, or the environment for `'production'`. |

## Usage

Create a config file in your app directory:

```php
<?php
// app/timber.config.php

use Studiometa\Foehn\Config\TimberConfig;

return new TimberConfig(
    templatesDir: ['views', 'templates'],
);
```

The `ConfigLoader` of Føhn reads the `*.config.php` files of each discovery location, such as the `app/` directory of the theme, and registers the object in the container. Føhn reads it when it initializes Timber. A file named for an environment, such as `timber.production.config.php`, applies only in that environment. See [Configuration](/guide/configuration).

### Multiple Template Directories

You can specify multiple directories where Timber will look for templates:

```php
return new TimberConfig(
    templatesDir: ['views', 'templates', 'blocks'],
);
```

Timber will search directories in order and use the first matching template.

### Twig Cache

Twig compiles each template to PHP before it renders it. Without a cache, Timber compiles each template again on each request. With the cache on, Twig writes the compiled templates in `wp-content/cache/foehn/twig` and loads them on the next requests.

| `twigCache`              | The cache is on                                                                |
| ------------------------ | ------------------------------------------------------------------------------ |
| `'production'` (default) | When the environment is `production`, as `wp_get_environment_type()` reads it. |
| `true`                   | In all environments.                                                           |
| `false`                  | Never. Timber compiles each template on each request.                          |

Another string is an error: the constructor throws an `InvalidArgumentException`.

```php
// app/timber.config.php: turn the cache off in all environments
return new TimberConfig(twigCache: false);
```

Føhn gives the directory to Twig through the `timber/twig/environment/options` filter, at priority 5. A filter of the project at the default priority runs after it and can change the options again.

::: warning A template edited on the server
When `WP_DEBUG` is off, Twig does not compare a compiled template with its source. A template that you edit on the server is not seen until you run `wp foehn cache:clear`. A deploy clears the cache: `composer install` removes `wp-content/cache/foehn/`, and [`wp foehn deploy`](/guide/cli-deploy#the-deploy-command) runs `cache:clear`.
:::

The [`twig-cache` check](/guide/verification#what-the-production-profile-checks) of `wp foehn verify --profile=production` fails when the cache is on and Twig cannot write its directory.

### Shared Twig Environment

Timber builds a new Twig environment for each `Timber::compile()`, `Timber::render()` and `Timber::compile_string()` call. On a page that renders many templates, such as blocks, sections or widgets, this cost adds up. With `shareTwigEnvironment`, Timber builds the environment once and reuses it for the other renders of the request.

```php
// app/timber.config.php
return new TimberConfig(shareTwigEnvironment: true);
```

Føhn turns on the `timber/twig/environment/shared` filter of Timber. The filter exists in Timber 2.6 and later. With Timber 2.5, the option has no effect: run `composer update timber/timber` to use it. Each render after the first saves the cost of building an environment: about 0.5 ms on the starter. The gain is large on a page that renders many templates, and too small to measure on a page that renders a few. One environment (about 160 KB) stays in memory.

::: warning Hooks are read once
Timber reads the `timber/twig`, `timber/twig/environment/options`, `timber/twig/filters`, `timber/twig/functions`, `timber/loader/twig` and similar hooks only when it builds the environment. Register them before the first render, for example in a hook class or a Twig extension that discovery finds. A hook that is added and removed around one render has no effect. Do not use this pattern to change `autoescape`, or to remove a function before you compile an untrusted string. On multisite, Timber builds the environment again after each `switch_to_blog()` and `restore_current_blog()`.
:::

::: warning Template paths
Timber builds a new loader for each `Timber::compile()` and `Timber::render()` call. A path that a `timber/twig` hook adds with `$twig->getLoader()->addPath()` is not used for these renders. Add template paths and Twig namespaces with the `timber/locations` or `timber/loader/loader` filter: Timber applies them to each loader.
:::

The hooks of Føhn (`#[AsTwigExtension]`, the `TwigCache` options and the template locations) are registered at boot, so the shared environment has them. `StudiometaUi` adds the `@ui` and `@svg` namespaces on `timber/loader/loader`.

### Default Behavior

If no `timber.config.php` file is present, Føhn uses the default `['templates']` directory. This means Timber will look for `.twig` files in `theme/templates/`.

## Related

- [Guide: Caching](/guide/caching)
- [Guide: Theme Conventions](/guide/theme-conventions)
- [Guide: Configuration](/guide/configuration)
- [Kernel](./kernel)
