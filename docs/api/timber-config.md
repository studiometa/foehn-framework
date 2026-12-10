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
     */
    public function __construct(
        public array $templatesDir = ['templates'],
        public bool|string $twigCache = self::TWIG_CACHE_IN_PRODUCTION,
    );

    public function cachesTwig(): bool;
}
```

## Properties

| Property       | Type                 | Default         | Description                                                                                                              |
| -------------- | -------------------- | --------------- | ------------------------------------------------------------------------------------------------------------------------ |
| `templatesDir` | `string[]`           | `['templates']` | Timber templates directory names                                                                                         |
| `twigCache`    | `bool\|'production'` | `'production'`  | Keep the compiled Twig templates in `wp-content/cache/foehn/twig`. `'production'` turns the cache on in production only. |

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

### Default Behavior

If no `timber.config.php` file is present, Føhn uses the default `['templates']` directory. This means Timber will look for `.twig` files in `theme/templates/`.

## Related

- [Guide: Caching](/guide/caching)
- [Guide: Theme Conventions](/guide/theme-conventions)
- [Guide: Configuration](/guide/configuration)
- [Kernel](./kernel)
