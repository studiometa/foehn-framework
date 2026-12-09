# Starter Theme

`studiometa/foehn-starter` is the minimum a new project needs: the boot, the configuration, the templates a theme cannot render without, and the front-end build. Nothing else.

That is deliberate. A starting point you delete half of is worse than one you add to, so the demonstrations live in [the demo project](/guide/demo) — every attribute the framework ships, in a theme you can read and run.

## Quick Start

### With DDEV (Recommended)

```bash
composer create-project studiometa/foehn-starter my-project
cd my-project
ddev start
npm install && npm run build
```

`composer create-project`:

1. Installs the dependencies
2. Generates `web/`, the symlinks and `wp-config.php`
3. Writes `.env` from `.env.example`, with new security keys
4. Writes the project files of the layers `studiometa/foehn-base` and `studiometa/foehn-base-dev`: the nginx rules, the test configuration, the Mago configuration. See [Layers](#layers)

To start from a prerelease, add `--stability=beta`. See [Prereleases](./upgrading.md#prereleases).

`ddev start`:

1. Starts PHP 8.5, MariaDB and nginx
2. Runs `composer install` when `vendor/` is missing (a fresh clone)
3. Installs WordPress with `admin` / `admin` and activates the theme, when WordPress is not installed

The hook is in `.ddev/config.yaml`. It does not change a site that is already installed.

Open your site, and seed the menus:

```bash
ddev launch              # Frontend
ddev launch /wp/wp-admin # Admin (admin / admin)
ddev wp foehn seed       # The header, footer and legal menus
```

### Without DDEV

```bash
composer create-project studiometa/foehn-starter my-project
cd my-project
# Edit .env: database credentials and WP_HOME
```

Then point the document root of your web server to the `web/` directory, install WordPress (`wp core install`) and activate the theme (`wp theme activate starter-theme`).

## Project Structure

```
my-project/
├── theme/                          # WordPress theme (versioned)
│   ├── app/
│   │   ├── ContextProviders/       # GlobalContextProvider — data every template gets
│   │   ├── Controllers/            # single, page, archive, search, 404, and the password form
│   │   ├── Hooks/                  # AssetHooks (Vite build), ThemeHooks (theme supports, excerpt)
│   │   ├── JsonLd/                 # PostJsonLd — the schema.org BlogPosting node of a post
│   │   ├── Menus/                  # header, footer, legal
│   │   ├── Migrations/             # Empty: the migrations of the project, for `wp foehn migrate`
│   │   ├── Seeders/                # MenusSeeder — the three menus, for `wp foehn seed`
│   │   ├── discovery.config.php    # Discovery cache, on in every environment
│   │   ├── foehn.config.php        # Framework configuration
│   │   ├── page-cache.config.php   # Static page cache, production only
│   │   └── proxy-cache.production.config.php # Purge of the nginx media cache, production only
│   ├── assets/
│   │   ├── css/app.css             # Tailwind entry point
│   │   ├── icons/                  # SVG icons, printed with icon()
│   │   └── js/app.js               # js-toolkit entry point
│   ├── templates/                  # Twig templates
│   │   ├── layouts/base.twig
│   │   ├── pages/                  # single, page, archive, search, 404, password
│   │   ├── sections/               # posts — the archive list, which can render alone
│   │   └── components/             # header, footer, card, pagination
│   ├── languages/                  # The translations of the theme, and update.sh
│   ├── functions.php               # Single boot line
│   └── style.css                   # Theme header
│
├── config/
│   ├── nginx/                      # nginx rules of Føhn, to include in the server configuration
│   └── wordpress.production.config.php # WordPress constants for production
├── public/                         # Files copied into web/ (robots.txt, .well-known/)
├── web/                            # Generated document root (gitignored)
│   ├── wp/                         # WordPress core, without its wp-content/
│   ├── wp-content/                 # Plugins, uploads
│   └── wp-config.php               # Generated config
│
├── tests/
│   ├── php/                        # Unit tests: composer test
│   └── smoke/                      # Tests against the site in ddev: composer test:smoke, run.sh
├── .ddev/                          # DDEV configuration
├── vite.config.js                  # Vite, with @studiometa/foehn-vite-plugin
├── mago.toml                       # Mago: lint, format, static analysis
├── phpunit.xml                     # The unit test suite
├── wp-cli.yml                      # WP-CLI: the path of WordPress core
├── AGENTS.md                       # Instructions for coding agents, with the Føhn block
├── .env                            # Environment variables
└── composer.json                   # Dependencies
```

Do not put files in `web/`: the next `composer install` does not keep them. Put the files that must be at the document root, such as `robots.txt` or `.well-known/security.txt`, in `public/`. See [Public Files](./public-files.md).

## What's Included

Every class in `theme/app/` is one a theme needs before it renders anything:

| Class                               | Why it is here                                                                                                             |
| ----------------------------------- | -------------------------------------------------------------------------------------------------------------------------- |
| `Controllers/`                      | Answer WordPress's template hierarchy — single, page, archive, search, 404                                                 |
| `Menus/`                            | The three locations `header.twig` and `footer.twig` read                                                                   |
| `Seeders/MenusSeeder`               | Creates the three menus with a Home link, so `wp foehn seed` fills an empty database                                       |
| `ContextProviders/`                 | Puts `current_year` and `is_home` in every template                                                                        |
| `Hooks/AssetHooks`                  | Enqueues the Vite build                                                                                                    |
| `Hooks/ThemeHooks`                  | Theme supports, excerpt length and more                                                                                    |
| `JsonLd/PostJsonLd`                 | The schema.org `BlogPosting` node of a post, built with `spatie/schema-org`: see [JSON-LD](./json-ld.md)                   |
| `Migrations/`                       | Empty. The [migrations](./migrations.md) of the project go here                                                            |
| `discovery.config.php`              | The [discovery cache](./discovery-cache.md), on in every environment                                                       |
| `foehn.config.php`                  | The framework's cleanup and security hooks                                                                                 |
| `page-cache.config.php`             | The [static page cache](./page-cache.md), on in production only                                                            |
| `proxy-cache.production.config.php` | The directory of the nginx media cache, so a deleted media is [purged](./images.md#purge-of-the-nginx-cache) in production |

The other files of the project:

| File                                     | Why it is here                                                                                              |
| ---------------------------------------- | ----------------------------------------------------------------------------------------------------------- |
| `theme/languages/`                       | The `.pot`, `.po` and `.mo` files of the theme, and `update.sh`, which updates them                         |
| `config/wordpress.production.config.php` | The WordPress constants of production. See [Installer Options](#installer-options)                          |
| `mago.toml`                              | The configuration of Mago. See [Static Analysis](#static-analysis)                                          |
| `AGENTS.md`                              | The instructions for coding agents, with the block of `wp foehn agents-md`. See [AI Agents](./ai-agents.md) |

## Layers

The starter does not require each Føhn package and each tool itself. It requires two layer packages, at the exact version of Føhn:

- `studiometa/foehn-base` requires Føhn, the installer, the scaffold plugin, WP-CLI and `composer/installers`.
- `studiometa/foehn-base-dev`, in `require-dev`, requires Pest, Mago and the WordPress stubs.

The two packages also ship project files. [`studiometa/foehn-scaffold`](./scaffold.md) writes them on each `composer install` and `composer update`, each with a mode:

| File                                     | Mode      | Who changes it                                                                     |
| ---------------------------------------- | --------- | ---------------------------------------------------------------------------------- |
| `config/nginx/foehn-http.conf`           | `managed` | The package. Add lines in `config/scaffold/config/nginx/foehn-http.conf.append`.   |
| `config/nginx/foehn-server.conf`         | `managed` | The package. Add lines in `config/scaffold/config/nginx/foehn-server.conf.append`. |
| `tests/php/Pest.php`                     | `managed` | The package. Add helpers in `config/scaffold/tests/php/Pest.php.append`.           |
| `tests/php/bootstrap.php`                | `managed` | The package.                                                                       |
| `mago-foehn.toml`                        | `managed` | The package. See [Static Analysis](#static-analysis).                              |
| `config/wordpress.production.config.php` | `merge`   | The project and the package: an update merges the change of the package.           |
| `wp-cli.yml`, `phpunit.xml`, `mago.toml` | `merge`   | The project and the package.                                                       |
| `tests/php/stubs.php`                    | `seed`    | The project. The package writes it only when it does not exist.                    |

Commit these files. A change of a `managed` file is lost at the next Composer run. `composer foehn:scaffold --check` exits with `1` when a file is not in the state that the packages ask for: add it to the CI of the project. See [Scaffold](./scaffold.md#the-base-layers).

`composer.json` keeps a line for `studiometa/foehn`, `studiometa/foehn-installer` and `studiometa/foehn-scaffold`, at the version of the layers. Do not remove them: without them, a prerelease of Føhn does not install. See [Exact pins in the project](./scaffold.md#exact-pins-in-the-project).

To share more files across many projects, such as the CI configuration, the deploy script or the local environment, build your own layer on top of these two packages. See [Agency Layer](./agency-layer.md).

There are no post types, blocks, taxonomies, settings pages or bindings. Add your own with the [`make:` commands](/guide/cli-scaffolding), or copy one from [the demo](/guide/demo).

### Security & Cleanup Hooks

`theme/app/foehn.config.php` opts into the framework's own:

```php
return new FoehnConfig(
    hooks: [
        CleanHeadTags::class,             // Remove unnecessary <head> tags
        DisableEmoji::class,              // Remove emoji scripts and styles
        DisableFileEditor::class,         // No theme or plugin file editor in the admin
        DisableGlobalStyles::class,       // No theme.json styles from core (the starter has no theme.json)
        DisableOembed::class,             // Remove oEmbed discovery
        DisableVersionDisclosure::class,  // Hide the WordPress version
        DisableXmlRpc::class,             // Disable XML-RPC and pingbacks
        GenericLoginErrors::class,        // Hide username enumeration on login
        StudiometaUi::class,              // The @ui and @svg Twig namespaces of studiometa/ui
        YouTubeNoCookieHooks::class,      // Use the no-cookie YouTube domain
    ],
);
```

`SecurityHeaders` and `RestApiAuth` are opt-in. If you enable `SecurityHeaders`, or set security headers in the server, also set them in the page cache `responseHeaders`: a cache hit served by nginx does not send them. See [Built-in Hooks](./hooks.md#security-hooks) and [The headers of a hit](./page-cache.md#the-headers-of-a-hit).

## DDEV Commands

```bash
ddev start              # Start the environment
ddev stop               # Stop the environment
ddev restart            # Restart after config changes
ddev launch             # Open site in browser
ddev ssh                # SSH into the container
ddev composer <cmd>     # Run Composer commands
ddev wp <cmd>           # Run WP-CLI commands
ddev describe           # Show URLs and info
```

## Unit Tests

`composer test` runs the Pest suite in `tests/php/` without WordPress. `studiometa/foehn-base-dev` writes `tests/php/Pest.php` and `tests/php/bootstrap.php` on each Composer run: do not change them (see [Layers](#layers)). `tests/php/bootstrap.php` loads two files of WordPress function stubs, in this order:

1. `tests/php/stubs.php`: the stubs of your project.
2. `vendor/studiometa/foehn/tests/wp-stubs.php`: the stubs of Føhn.

Each WordPress function in the Føhn file is defined only when it does not exist yet. So a function that you define in `tests/php/stubs.php` is the one your tests call. A Føhn release that adds a stub with the same name does not change this:

```php
<?php
// tests/php/stubs.php

function get_posts(array $args = []): array
{
    return $GLOBALS['test_posts'] ?? [];
}
```

Do not load your stubs after the Føhn file. A function that Føhn already defined then stops your suite with "Cannot redeclare".

The Føhn stubs record their calls. `wp_stub_reset()` clears the recorded calls and the stored values, `wp_stub_get_calls('add_action')` returns the calls of one function, and `wp_stub_set_conditional('is_single', true)` sets the answer of a conditional tag. The other `wp_stub_*` helpers and the values that the stubs return can change in a release. When a test depends on one exact return value, define that function in `tests/php/stubs.php`.

## Static Analysis

`composer analyse` runs `mago analyse` on `theme/app/`, with the configuration in `mago.toml`. It reads the code in `vendor/` and the WordPress stubs of `php-stubs/wordpress-stubs`, and it has no baseline. After `composer update`, it lists each class that uses a Føhn class, interface or method that the update removed or changed, before the site runs.

`composer lint` runs `mago lint`, `mago fmt --check` and `mago --config mago-foehn.toml guard`. `composer fix` corrects what the first two report. The guard checks the [conventions of Føhn](./scaffold.md#the-conventions-of-foehn): the code of the project does not use the internal classes of Føhn, or the parts of Tempest that Føhn keeps for its own use.

To check the code that calls a plugin, add the plugin folder to `includes` in `mago.toml`, for example `web/wp-content/plugins`.

## Customizing the Starter

### Rename the Theme

The name `starter-theme` or `foehn-starter` is in these files. Change each one:

1. `composer.json`: `name`, and `extra.foehn.theme-name` (the theme directory in `web/wp-content/themes/`)
2. `package.json`: `name`
3. `theme/style.css`: `Theme Name` and `Text Domain`
4. `theme/app/Hooks/AssetHooks.php`: the `starter-styles` and `starter-app` handles
5. `.ddev/config.yaml`: `name`, and `WP_HOME` in `.env.example` and `.env`, together. A different name makes WordPress redirect to a host that ddev does not serve.

Then run `composer install` to regenerate the symlinks, `ddev restart`, and `ddev wp theme activate <your-theme-name>`.

### Installer Options

`studiometa/foehn-installer` generates `web/` on each `composer install` and `composer update`. Its options go in `extra.foehn` of `composer.json`. Each option is optional:

| Option           | Default      | Description                                      |
| ---------------- | ------------ | ------------------------------------------------ |
| `web-dir`        | `web`        | The document root it generates                   |
| `wp-dir`         | `wp`         | The WordPress core directory in the web root     |
| `theme-dir`      | `theme`      | The theme source directory it links              |
| `theme-name`     | `theme`      | The theme directory name in `wp-content/themes/` |
| `mu-plugins-dir` | `mu-plugins` | The must-use plugins directory it links          |
| `config-dir`     | `config`     | The directory of the WordPress config files      |
| `public-dir`     | `public`     | The directory it copies into the web root        |

The generated `web/wp-config.php` reads `.env`, then loads two optional files from the config directory:

1. `config/wordpress.config.php`, in every environment.
2. `config/wordpress.<environment>.config.php`, for example `config/wordpress.staging.config.php`. The environment is `WP_ENVIRONMENT_TYPE`, or `WP_ENV` when it is empty, or `production`.

Put `define()` calls there for the constants that `wp-config.php` does not define, for example `S3_UPLOADS_USE_INSTANCE_PROFILE`. The files run before the rest of `wp-config.php`, so a constant it defines too, such as `DB_NAME` or `WP_DEBUG`, gives a PHP warning: set these in the environment instead. Do not edit `web/wp-config.php`: the next `composer install` writes it again. See the [installer README](https://github.com/studiometa/foehn-framework/tree/main/packages/installer).

### Add Plugins

Add WordPress plugins via Composer using [wpackagist](https://wpackagist.org/):

```bash
ddev composer require wpackagist-plugin/wordpress-seo
```

Commercial plugins are not on wpackagist. ACF Pro, for example, has its own Composer repository: see the [ACF documentation](https://www.advancedcustomfields.com/resources/installing-acf-pro-with-composer/).

### Add Must-Use Plugins

WordPress loads only the PHP files at the top of `web/wp-content/mu-plugins/`. The `00-loader.php` that the installer generates also loads each folder there, sorted by name, then the files of your `mu-plugins/` directory. So the code in `mu-plugins/` can use the functions and classes of a Composer mu-plugin.

In each folder, the loader loads `<folder>/<folder>.php`, for example `s3-uploads/s3-uploads.php`. When this file does not exist, it loads the first PHP file at the top of the folder, sorted by name, that has a `Plugin Name:` header.

A package of type `wordpress-muplugin` goes to `web/wp-content/mu-plugins/` with the starter `composer.json`. To install a package of another type as a must-use plugin, add its name to the `mu-plugins` path in `extra.installer-paths`. `composer/installers` uses the first path that matches, so this path stays before the `plugins` path:

```json
"installer-paths": {
  "web/wp-content/mu-plugins/{$name}/": [
    "type:wordpress-muplugin",
    "humanmade/s3-uploads",
    "woocommerce/action-scheduler"
  ],
  "web/wp-content/plugins/{$name}/": ["type:wordpress-plugin"]
}
```

Then run `composer require humanmade/s3-uploads`.

### Environment Variables

The `.env` file controls database connection and environment:

```env
DB_NAME=db
DB_USER=db
DB_PASSWORD=db
DB_HOST=db

# local, development, staging or production
WP_ENVIRONMENT_TYPE=local
WP_DEBUG=true
WP_HOME=https://my-project.ddev.site

# Locally only: run WordPress cron on page loads
DISABLE_WP_CRON=false
```

`WP_ENVIRONMENT_TYPE` is the name WordPress itself uses, and the one every part of the framework reads through [`Env`](/api/helpers#env). Anything outside `production` is treated as non-production: the page cache stays inert and the indexing guard keeps the site out of search results.

The generated `wp-config.php` turns the WordPress pseudo-cron off unless `DISABLE_WP_CRON=false`. `.env.example` sets it to `false`, so cron runs in a local project. In production, remove the line and run a real cron (see [Deployment](#deployment)).

## Dependency Updates

The starter ships a `renovate.json` for [Renovate](https://docs.renovatebot.com/):

```json
{
  "$schema": "https://docs.renovatebot.com/renovate-schema.json",
  "extends": ["github>studiometa/renovate-config"],
  "vulnerabilityAlerts": {
    "minimumReleaseAge": null
  },
  "packageRules": [
    {
      "description": "Every Føhn package carries the same version and requires the others at that exact version, so they move together",
      "matchPackageNames": ["studiometa/foehn*", "@studiometa/foehn-*"],
      "groupName": "Føhn",
      "groupSlug": "foehn",
      "major": {
        "enabled": true
      }
    }
  ]
}
```

- The shared preset [`studiometa/renovate-config`](https://github.com/studiometa/renovate-config) sets the rules: an update waits 3 days after its release (`minimumReleaseAge`), merges automatically when all checks pass, and the dependency dashboard lists what is pending.
- `vulnerabilityAlerts` removes the 3-day wait from security updates.
- The `Føhn` group puts `studiometa/foehn`, `studiometa/foehn-base`, `studiometa/foehn-base-dev`, `studiometa/foehn-installer`, `studiometa/foehn-scaffold` and `@studiometa/foehn-vite-plugin` in one pull request, also for a major version. Each Føhn package requires the others at the same exact version, so one package alone cannot update.
- Renovate runs Composer without plugins, so the update does not write the files of the layers. A self-hosted Renovate can run `composer foehn:scaffold --from-lock=HEAD` after the update, and commit the files. See [Scaffold](./scaffold.md#renovate).

To use it, install the [Renovate GitHub App](https://github.com/apps/renovate) on the repository of the project. The shared preset sets `"platform": "github"`.

## Deployment

For each release in production, in this order. The [deploy script of the demo](https://github.com/studiometa/foehn-framework/blob/main/packages/demo/config/forge/deploy.sh) is a worked example.

1. Set `WP_ENVIRONMENT_TYPE=production` and `WP_DEBUG=false` in the environment. Remove the `DISABLE_WP_CRON=false` line that `composer install` copies from `.env.example` into a new `.env`: production uses a real cron.
2. Install the dependencies: `composer install --no-dev`. The installer generates `web/`, copies `public/` into it, and clears the discovery cache and the page cache of the previous release.
3. Build the front-end: `npm ci && npm run build`.
4. Reload PHP-FPM, so OPcache forgets the code of the previous release.
5. Run the Føhn steps of the release with the WP-CLI of the project: `vendor/bin/wp foehn deploy --warm`. It writes the security keys that are missing (see [Security Keys](./cli-deploy.md#security-keys)), runs the [migrations](./migrations.md), clears the discovery cache and the page cache, fills the page cache again, and checks the release with `wp foehn verify --profile=production`. It stops at the first step that fails, with a status that is not `0`. Clearing the page cache is necessary with [bucket storage](./page-cache.md#storing-pages-in-the-bucket): the bucket keeps the pages of the previous release. See [The deploy command](./cli-deploy.md#the-deploy-command).
6. Write the nginx snippet of the page cache, and include it in the server block: `vendor/bin/wp foehn cache:config --server=nginx --write`. See [Installing the fast path](./page-cache.md#installing-the-fast-path).

Run WordPress cron from a real cron, every minute: `wp cron event run --due-now`. See [The real cron](./verification.md#the-real-cron).

The discovery cache is on (`DiscoveryCacheStrategy::FULL` in `app/discovery.config.php`). `composer install` clears it, and the first request writes it again.

### Behind a Proxy That Terminates TLS

When a load balancer or a CDN terminates TLS and sends the requests to nginx and PHP-FPM over HTTP, WordPress does not know that the visitor uses HTTPS: `is_ssl()` is false, and WordPress writes `http://` URLs and redirects. Set this variable in the environment:

```ini
FOEHN_TRUST_FORWARDED_PROTO=true
```

The generated `wp-config.php` then sets `$_SERVER['HTTPS']` to `on` when the `X-Forwarded-Proto` header of the request says `https`. With a list such as `https, http`, the first value counts.

**Only trust the header from the proxy.** A client can send `X-Forwarded-Proto` itself. Turn this on only when the server accepts requests from the proxy alone (a firewall or a private network), and the proxy replaces the header with its own value. It is off by default.

The [Docker image](./docker-image.md) maps the header in its nginx configuration and does not need this variable.

## Next steps

- [Configuration](/guide/configuration): change the settings of Føhn.
- [Directory Structure](/guide/theme-conventions): where each class and template goes.
- [Post Types](/guide/post-types): add your first post type, with [`#[AsPostMeta]`](/api/as-post-meta) for its fields.
- [Scaffolding Commands](/guide/cli-scaffolding): create classes with `make:*`.
- [The demo](/guide/demo): one worked example of each attribute.
