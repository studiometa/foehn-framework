# Foehn Base

The base layer of a [Føhn](https://github.com/studiometa/foehn-framework) project: the Føhn packages, WP-CLI and the generic project files.

> **Note**
> This package is part of the [Føhn Framework](https://github.com/studiometa/foehn-framework) monorepo.
> Please report issues and submit pull requests in the [main repository](https://github.com/studiometa/foehn-framework).

## What it does

A project requires this package instead of each Føhn package. It requires:

- `studiometa/foehn`, `studiometa/foehn-installer` and `studiometa/foehn-scaffold`, at the same exact version as this package,
- `wp-cli/wp-cli-bundle` and `composer/installers`.

[`studiometa/foehn-scaffold`](https://studiometa.github.io/foehn-framework/guide/scaffold) writes these files into the project on each `composer install` and `composer update`:

| File                                     | Mode      | Contents                                                                     |
| ---------------------------------------- | --------- | ---------------------------------------------------------------------------- |
| `config/nginx/foehn-http.conf`           | `managed` | The rate limit zones of `/_image/` and of the browser error endpoint.        |
| `config/nginx/foehn-server.conf`         | `managed` | The `/_image/` rule for uploads on the local disk, and the browser endpoint. |
| `config/wordpress.production.config.php` | `merge`   | The WordPress constants of production.                                       |
| `wp-cli.yml`                             | `merge`   | The path of WordPress core for WP-CLI.                                       |

## Installation

```bash
composer require studiometa/foehn-base:<version> studiometa/foehn:<version> \
  studiometa/foehn-installer:<version> studiometa/foehn-scaffold:<version>
```

`<version>` is one exact version, the same for the four packages. The project requires `studiometa/foehn`, `studiometa/foehn-installer` and `studiometa/foehn-scaffold` too, at the version of `studiometa/foehn-base`. Composer reads the stability flags only in the root `composer.json`: without these lines, a prerelease does not install. Allow the plugins in `config.allow-plugins`:

```json
{
  "config": {
    "allow-plugins": {
      "composer/installers": true,
      "studiometa/foehn-installer": true,
      "studiometa/foehn-scaffold": true
    }
  }
}
```

The development tools are in [`studiometa/foehn-base-dev`](https://github.com/studiometa/foehn-framework/tree/main/packages/base-dev). See [Scaffold](https://studiometa.github.io/foehn-framework/guide/scaffold#the-base-layers).

## License

MIT
