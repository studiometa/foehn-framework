# Installer

WordPress expects its files in one web root: the core, `wp-config.php`, the themes, the plugins. A Composer project keeps them apart: the core and the plugins in Composer packages, the theme in `theme/`, the secrets in the environment. `studiometa/foehn-installer` is a Composer plugin that builds the web root from the project, on each `composer install` and `composer update`. The web root is generated: do not edit its files, and do not commit them.

```bash
composer install
```

```
Foehn: Generating web root...
  Updated: web/wp-config.php
  Symlinked: web/wp-content/themes/theme → ../../../theme
  Generated: security keys in .env
  Cleared: web/wp-content/cache/foehn
Foehn: Web root generated successfully.
```

The starter requires the installer. A project made without the starter adds it with `composer require studiometa/foehn-installer`. The installer runs when the project has a `theme/` directory (or the `theme-dir` of its configuration), or an `extra.foehn` section in `composer.json`.

## What each install does

Each `composer install` and `composer update` runs these steps, in this order:

| Step                   | What it does                                                                                                                                                     |
| ---------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Directories            | Creates `web/`, `web/wp-content/` and its `themes/`, `plugins/`, `mu-plugins/`, `uploads/` and `foehn/` directories, when they are missing.                      |
| Core content           | Removes `web/wp/wp-content/`, the default themes and plugins of the WordPress core package. WordPress does not load them, and the web server would serve them.   |
| `index.php`            | Writes the front controller, which loads `wp/wp-blog-header.php`.                                                                                                |
| `wp-config.php`        | Writes the configuration. See [`wp-config.php`](#wp-config-php).                                                                                                 |
| `.env`                 | Copies `.env.example` to `.env`, when `.env` does not exist.                                                                                                     |
| Theme                  | Symlinks `theme/` to `web/wp-content/themes/<theme-name>`, and removes an old symlink to the same theme left by a previous `theme-name`.                         |
| Must-use plugins       | Symlinks `mu-plugins/` to `web/wp-content/mu-plugins/_custom`, when the directory exists.                                                                        |
| Must-use plugin loader | Writes `web/wp-content/mu-plugins/00-loader.php`. See [Must-use plugins](#must-use-plugins).                                                                     |
| Page cache drop-in     | Writes `web/wp-content/advanced-cache.php`. It does nothing until a [page cache](/guide/page-cache) config turns the cache on.                                   |
| Maintenance drop-in    | Writes `web/wp-content/maintenance.php`. See [Maintenance page](#maintenance-page).                                                                              |
| Editor scripts         | Copies `editor.js`, `schedule.js` and `prepublish-checks.js` of `studiometa/foehn` to `web/wp-content/foehn/`, so the block editor loads them from a public URL. |
| Public files           | Copies the files of `public/` to the web root. See [Public Files](/guide/public-files).                                                                          |
| Security keys          | Writes the missing keys to `.env`, on a first install. See [Security keys](#security-keys).                                                                      |
| Caches                 | Removes `web/wp-content/cache/foehn/`: the discovery cache and the page cache describe the code that the install has just replaced.                              |

A symlink target that is a real directory is not replaced: the installer shows a warning and keeps it.

The caches are removed at their default place only. A project that sets `DiscoveryConfig::$cachePath` or `PageCacheConfig::$path` runs `wp foehn discovery:clear` and `wp foehn cache:clear` on deploy. When the directory is not writable, the installer shows a warning with these commands.

## Configuration

The options go in `extra.foehn` of `composer.json`. All are optional.

```json
{
  "extra": {
    "foehn": {
      "theme-name": "my-theme"
    }
  }
}
```

| Option           | Default      | Description                                                      |
| ---------------- | ------------ | ---------------------------------------------------------------- |
| `web-dir`        | `web`        | The web root (the document root of the web server).              |
| `wp-dir`         | `wp`         | The WordPress core directory, in the web root.                   |
| `theme-dir`      | `theme`      | The theme directory of the project, symlinked into the web root. |
| `theme-name`     | `theme`      | The name of the theme directory in `wp-content/themes/`.         |
| `mu-plugins-dir` | `mu-plugins` | The directory of the project's must-use plugins.                 |
| `config-dir`     | `config`     | The directory of the `wordpress*.config.php` files.              |
| `public-dir`     | `public`     | The directory copied into the web root.                          |

## `wp-config.php` {#wp-config-php}

The generated `wp-config.php` loads the Composer autoloader, then `.env` with `vlucas/phpdotenv`. A variable that the environment already has wins over `.env`. Then it loads the configuration files of `config/`, when they exist:

1. `config/wordpress.config.php`;
2. `config/wordpress.<environment>.config.php`, such as `wordpress.production.config.php`.

These files run before the constants below. The generated file keeps the `S3_UPLOADS_*` constants and the security keys that a config file defines. It defines the other constants of the table itself, so set them in the environment, not in a config file.

### Environment variables

| Variable                                | Default            | Effect                                                                                                                                |
| --------------------------------------- | ------------------ | ------------------------------------------------------------------------------------------------------------------------------------- |
| `DB_NAME`                               | `wordpress`        | The database name.                                                                                                                    |
| `DB_USER`                               | `root`             | The database user.                                                                                                                    |
| `DB_PASSWORD`                           | `''`               | The database password.                                                                                                                |
| `DB_HOST`                               | `localhost`        | The database host.                                                                                                                    |
| `DB_CHARSET`                            | `utf8mb4`          | The database charset.                                                                                                                 |
| `DB_PREFIX`                             | `wp_`              | The table prefix.                                                                                                                     |
| `WP_HOME`                               | `http://localhost` | The URL of the site. `WP_CONTENT_URL` is `WP_HOME/wp-content`.                                                                        |
| `WP_SITEURL`                            | `WP_HOME/wp`       | The URL of WordPress core.                                                                                                            |
| `WP_ENVIRONMENT_TYPE`                   | `production`       | The environment: it selects `wordpress.<environment>.config.php` and gives `wp_get_environment_type()`.                               |
| `WP_ENV`                                | —                  | An alias of `WP_ENVIRONMENT_TYPE`, read only when `WP_ENVIRONMENT_TYPE` is absent or empty.                                           |
| `WP_DEBUG`                              | `false`            | Sets `WP_DEBUG`, `WP_DEBUG_LOG` and `SCRIPT_DEBUG`.                                                                                   |
| `WP_POST_REVISIONS`                     | `5`                | The number of revisions kept for each post.                                                                                           |
| `DISABLE_WP_CRON`                       | `true`             | Turns off the pseudo-cron of WordPress. The host runs `wp cron event run --due-now` on a schedule. See [Cron](/guide/cron).           |
| `FOEHN_TRUST_FORWARDED_PROTO`           | `false`            | Sets HTTPS from the `X-Forwarded-Proto` header of a proxy that ends TLS. Turn it on only when every request comes through this proxy. |
| `S3_UPLOADS_BUCKET`                     | —                  | Puts the uploads in this bucket. Without it, the `S3_UPLOADS_*` constants are not defined. See [Uploads](/guide/uploads).             |
| `S3_UPLOADS_REGION`                     | `auto`             | The region of the bucket.                                                                                                             |
| `S3_UPLOADS_BUCKET_URL`                 | —                  | The public URL of the bucket.                                                                                                         |
| `S3_UPLOADS_DISABLE_REPLACE_UPLOAD_URL` | —                  | Keeps the URLs of the uploads on the domain of the site, when the web server maps `/wp-content/uploads/` to the bucket.               |
| `AWS_ACCESS_KEY_ID`                     | —                  | Gives `S3_UPLOADS_KEY`.                                                                                                               |
| `AWS_SECRET_ACCESS_KEY`                 | —                  | Gives `S3_UPLOADS_SECRET`.                                                                                                            |
| `AUTH_KEY` … `NONCE_SALT`               | —                  | The eight security keys. See [Security keys](#security-keys).                                                                         |

### Derived constants

| Constant             | Value                                                                        |
| -------------------- | ---------------------------------------------------------------------------- |
| `WP_DEBUG_DISPLAY`   | `WP_DEBUG`, but never in `production`.                                       |
| `DISALLOW_FILE_MODS` | `true` in `production`: no plugin or theme install or update from the admin. |
| `DISALLOW_FILE_EDIT` | Always `true`: no file editor in the admin.                                  |
| `WP_CACHE`           | Always `true`, so WordPress loads the page cache drop-in.                    |
| `WP_CONTENT_DIR`     | `web/wp-content`.                                                            |

## Security keys

On a first install, the installer writes the eight security keys to `.env`, as random values. It writes a key that is missing or that has no value, such as the empty names of `.env.example`. It never replaces a key that has a value, because new keys log every user out.

It writes nothing when `config/wordpress-salts.config.php` exists, or when all eight keys are in the environment that Composer runs in, such as container variables. `wp-config.php` refuses a production request when a key is missing or still starts with `change-me-`, and uses insecure keys in other environments. `wp foehn salts:generate` writes the missing keys on a server. See [Security keys](/guide/cli-deploy#security-keys).

## Must-use plugins

WordPress loads only the PHP files at the top of `wp-content/mu-plugins/`. The generated `00-loader.php` loads the rest, in this order:

1. Each folder in `wp-content/mu-plugins/`, sorted by name. The loader loads `<folder>/<folder>.php` when it exists. Otherwise, it loads the first PHP file at the top of the folder, sorted by name, that has a `Plugin Name:` header in its first 8 KB. A folder with no such file is not loaded. The loader skips `_custom` and the folders whose name starts with a dot.
2. Each PHP file of `_custom/`, which is your `mu-plugins/` directory, sorted by name.

The Composer mu-plugins load first, so the code of your `mu-plugins/` can use their functions and classes.

The loader loads nothing until WordPress is installed. Before that, a plugin can create its own tables, as Action Scheduler does: WordPress then finds tables but no `wp_options`, and `wp core install` stops with "One or more database tables are unavailable". If an earlier install left such tables, drop them before you install WordPress.

To install a Composer package as a must-use plugin, give its name in the `installer-paths` of `composer.json`. `composer/installers` uses the first path that matches a package, so put the `mu-plugins` path first:

```json
{
  "extra": {
    "installer-paths": {
      "web/wp-content/mu-plugins/{$name}/": [
        "type:wordpress-muplugin",
        "humanmade/s3-uploads",
        "woocommerce/action-scheduler"
      ],
      "web/wp-content/plugins/{$name}/": ["type:wordpress-plugin"]
    }
  }
}
```

## Maintenance page

While `.maintenance` exists (`wp maintenance-mode activate`, or a core, plugin or theme update), WordPress loads `wp-content/maintenance.php` and stops, before the theme, the plugins and the database. The generated drop-in sends a `503` with `Retry-After: 600`, then prints `theme/maintenance.php` when the theme has one, and a plain page when it does not.

`theme/maintenance.php` is a plain PHP or HTML file. WordPress functions, Twig and the database are not available. Link the styles with a path, or put them inline.

## Generated structure

```
web/                            ← Document root (nginx/apache)
├── index.php                   ← Generated front controller
├── robots.txt                  ← Copied from public/
├── wp-config.php               ← Generated configuration
├── wp/                         ← WordPress core (via composer), without its wp-content/
└── wp-content/
    ├── themes/
    │   └── my-theme → ../../../theme/
    ├── plugins/                ← Composer-managed plugins
    ├── mu-plugins/
    │   ├── 00-loader.php       ← Generated loader
    │   ├── s3-uploads/         ← Composer-managed mu-plugin
    │   └── _custom → ../../../mu-plugins/
    ├── foehn/                  ← Copied editor scripts
    ├── advanced-cache.php      ← Generated page cache drop-in
    ├── maintenance.php         ← Generated maintenance page drop-in
    └── uploads/
```

## Next steps

- [Configuration](/guide/configuration): the config files of the theme.
- [Public Files](/guide/public-files): `robots.txt` and the other files of the web root.
- [Deploy Commands](/guide/cli-deploy): what a deploy runs after `composer install`.
