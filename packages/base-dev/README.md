# Foehn Base Dev

The development layer of a [Føhn](https://github.com/studiometa/foehn-framework) project: the test and analysis tools, and their configuration files.

> **Note**
> This package is part of the [Føhn Framework](https://github.com/studiometa/foehn-framework) monorepo.
> Please report issues and submit pull requests in the [main repository](https://github.com/studiometa/foehn-framework).

## What it does

A project requires this package in `require-dev`. It requires Pest, Mago and `php-stubs/wordpress-stubs` in its own `require`: Composer does not install the `require-dev` of a dependency.

[`studiometa/foehn-scaffold`](https://studiometa.github.io/foehn-framework/guide/scaffold) writes these files into the project on each `composer install` and `composer update`:

| File                      | Mode      | Contents                                                                        |
| ------------------------- | --------- | ------------------------------------------------------------------------------- |
| `tests/php/Pest.php`      | `managed` | The Pest helpers of a Føhn theme: `createFakeViewEngine()`, `createFakePost()`. |
| `tests/php/bootstrap.php` | `managed` | Loads the autoloader, the stubs of the project, then the stubs of Føhn.         |
| `tests/php/stubs.php`     | `seed`    | The WordPress stubs of the project.                                             |
| `phpunit.xml`             | `merge`   | The unit test suite in `tests/php/Unit`, for the code in `theme/app`.           |
| `mago.toml`               | `merge`   | The configuration of Mago for `theme/app`.                                      |
| `mago-foehn.toml`         | `managed` | The conventions of Føhn, checked by `mago --config mago-foehn.toml guard`.      |

`composer install --no-dev` does not install this package, and does not change its files.

## Installation

```bash
composer require --dev studiometa/foehn-base-dev:<version>
```

`<version>` is the exact version of `studiometa/foehn-base`. Allow the plugins in `config.allow-plugins`:

```json
{
  "config": {
    "allow-plugins": {
      "carthage-software/mago": true,
      "pestphp/pest-plugin": true,
      "studiometa/foehn-scaffold": true
    }
  }
}
```

See [Scaffold](https://studiometa.github.io/foehn-framework/guide/scaffold#the-base-layers).

## License

MIT
