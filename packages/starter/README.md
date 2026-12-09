# Foehn Starter Theme

A minimal WordPress theme powered by [Føhn](https://github.com/studiometa/foehn-framework): the boot, the configuration, the templates a theme cannot render without, and the front-end build. Nothing else.

That is deliberate. A starting point you delete half of is worse than one you add to, so what is here is what every project needs, and the demonstrations live in [`studiometa/foehn-demo`](https://github.com/studiometa/foehn-demo) — every attribute the framework ships, in a working theme you can read.

> **Note**
> This package is part of the [Føhn Framework](https://github.com/studiometa/foehn-framework) monorepo.
> Please report issues and submit pull requests in the [main repository](https://github.com/studiometa/foehn-framework).

## Quick start with DDEV

```bash
composer create-project studiometa/foehn-starter my-project
cd my-project
ddev start
npm install && npm run build
```

`composer create-project` installs the dependencies, generates `web/` and `wp-config.php`, writes `.env` from `.env.example` with new security keys, and writes the project files of the layers (see [Layers](#layers)). `ddev start` starts PHP 8.5, MariaDB and nginx. When WordPress is not installed, it installs it with `admin` / `admin` and activates the theme. When `vendor/` is missing (a fresh clone), it runs `composer install` first.

```bash
ddev launch              # the site
ddev launch /wp/wp-admin # the admin
ddev wp foehn seed       # the header, footer and legal menus
```

Before you change the ddev project name, read [Rename the theme](https://studiometa.github.io/foehn-framework/guide/starter-theme#rename-the-theme): the name is also in `WP_HOME`.

## Quick start without DDEV

```bash
composer create-project studiometa/foehn-starter my-project
cd my-project
# Edit .env: database credentials and WP_HOME
```

Then point the document root of your web server at `web/`, install WordPress (`wp core install`) and activate the theme (`wp theme activate starter-theme`).

## What is here

```
my-project/
├── theme/
│   ├── app/
│   │   ├── ContextProviders/       # GlobalContextProvider — data every template gets
│   │   ├── Controllers/            # single, page, archive, search, 404, and the password form
│   │   ├── Hooks/                  # AssetHooks (Vite build), ThemeHooks (text domain, theme supports, excerpt)
│   │   ├── JsonLd/                 # PostJsonLd — the schema.org BlogPosting node of a post
│   │   ├── Menus/                  # header, footer, legal
│   │   ├── Migrations/             # changes to the data, run once on each site by `wp foehn migrate` (empty)
│   │   ├── Seeders/                # MenusSeeder — the three menus, for `wp foehn seed`
│   │   ├── discovery.config.php    # discovery cache
│   │   ├── foehn.config.php        # opt-in cleanup and security hooks
│   │   ├── page-cache.config.php   # static page cache, production only
│   │   └── proxy-cache.production.config.php # purge of the nginx media cache, production only
│   ├── assets/
│   │   ├── css/app.css             # Tailwind entry point
│   │   ├── icons/                  # SVG icons, printed with icon()
│   │   └── js/app.js               # js-toolkit entry point
│   ├── languages/                  # starter-theme.pot, fr_FR.po and fr_FR.mo, update.sh
│   ├── templates/
│   │   ├── layouts/base.twig
│   │   ├── pages/                  # single, page, archive, search, 404, password
│   │   ├── sections/               # posts — the archive list, which can render alone
│   │   └── components/             # header, footer, card, pagination
│   ├── functions.php               # one line: Kernel::boot()
│   └── style.css
│
├── tests/
│   ├── php/                        # unit tests: `composer test`
│   └── smoke/                      # tests against the site in ddev: `composer test:smoke`, run.sh
├── .ddev/                          # DDEV configuration
├── config/
│   ├── nginx/                      # nginx rules of Føhn, to include in the server configuration
│   └── wordpress.production.config.php # WordPress constants of production
├── vite.config.js                  # Vite, with @studiometa/foehn-vite-plugin
├── public/                         # files copied into web/ (robots.txt, .well-known/)
├── web/                            # generated document root (gitignored)
├── .env                            # environment variables, written from .env.example
├── AGENTS.md                       # instructions for coding agents
├── mago.toml                       # Mago: lint, format, static analysis
├── phpunit.xml                     # the unit test suite
├── wp-cli.yml                      # WP-CLI: the path of WordPress core
├── composer.json
├── package.json
└── renovate.json                   # dependency updates
```

Every class here is one a theme needs before it renders anything: the controllers that answer WordPress's template hierarchy, the menus the header and footer templates read, the context provider that puts `current_year` in the footer, the theme supports and the asset hooks. `MenusSeeder` fills the three menus, so an empty database gets them back with `wp foehn seed`.

`foehn.config.php` opts into the framework's own cleanup and security hooks — `CleanHeadTags`, `DisableEmoji`, `DisableFileEditor`, `DisableGlobalStyles`, `DisableOembed`, `DisableVersionDisclosure`, `DisableXmlRpc`, `GenericLoginErrors`, `StudiometaUi`, `YouTubeNoCookieHooks`. `discovery.config.php` turns the discovery cache on. `page-cache.config.php` turns the static page cache on in production. `proxy-cache.production.config.php` gives the directory of the nginx media cache of the [runtime image](https://studiometa.github.io/foehn-framework/guide/docker-image), so Føhn deletes the cached file of a deleted media. `config/wordpress.production.config.php` defines the WordPress constants of production, such as the prefetch on hover of the page cache.

The starter has no error reporter: a project picks its error tracker. To send the exceptions that code reports to Sentry or OpenTelemetry, add a class of one line in `theme/app/`. See [Error reporting](https://studiometa.github.io/foehn-framework/guide/error-reporting#turn-on-sentry-or-opentelemetry).

Put the files that must be at the document root, such as `robots.txt` or `.well-known/security.txt`, in `public/`. See [Public files](https://studiometa.github.io/foehn-framework/guide/public-files).

## Translations

The templates print their texts in English, with the `starter-theme` text domain: `{{ __('Skip to content', 'starter-theme') }}`. `ThemeHooks` loads `theme/languages/<locale>.mo`. The starter ships a French translation, `fr_FR.po` and `fr_FR.mo`. With Polylang, the locale is the language of the page.

After you add or change a string, run the script below. It writes `starter-theme.pot` from the PHP classes (WP-CLI) and from the Twig templates (xgettext), merges the new strings into each `.po` file and compiles its `.mo` file. Translate the new strings in the `.po` file, then run it again. To add a language, copy `starter-theme.pot` to `<locale>.po`, set its `Language` and `Plural-Forms` headers, and translate it.

```bash
ddev exec theme/languages/update.sh
```

If you rename the text domain, change it in `style.css`, in `ThemeHooks`, in the templates and in `update.sh`.

## Adding to it

```bash
ddev wp foehn make:post-type product
ddev wp foehn make:block hero
ddev wp foehn make:controller Product --templates=single-product
ddev wp foehn discovery:list          # what the framework found, and where
```

Or read [the demo](https://github.com/studiometa/foehn-demo), which has one of everything already written.

## AI agents

`AGENTS.md` tells a coding agent (Claude Code, Codex…) how to work in this project. In short: read the Føhn [Agent Skills](https://agentskills.io/) at the versions the project has installed, then read what the project declares, before writing code:

```bash
ddev wp foehn skill                       # the skills of the installed packages
ddev wp foehn skill foehn                 # print one
ddev wp foehn inspect --format=json       # post types, blocks, templates, context keys…
```

The skills are read from `vendor/` and `node_modules/`, so they follow `composer update` and `npm update` with nothing to pin. To install them in an agent's own skill directory instead, see [AI Agents](https://studiometa.github.io/foehn-framework/guide/ai-agents).

`AGENTS.md` holds a generated Føhn block between `<!-- foehn:begin -->` and `<!-- foehn:end -->`: the first commands an agent runs, and an index of the installed skills and their references. After `composer update` or `npm update`, refresh it and commit the change. The command changes nothing outside the markers:

```bash
ddev wp foehn agents-md
```

## Front-end

```bash
npm install
npm run dev             # Vite dev server, with HMR into WordPress
npm run build           # production build
npm run lint            # JS, CSS and Twig
npm run fix
```

There is no JavaScript test setup here, because there is no JavaScript to test yet. [The demo](https://github.com/studiometa/foehn-demo) has one configured with Vitest and Playwright, ready to copy.

## Dependency updates

`renovate.json` configures [Renovate](https://docs.renovatebot.com/). It extends the shared preset [`studiometa/renovate-config`](https://github.com/studiometa/renovate-config): an update waits 3 days after its release, merges automatically when all checks pass, and the dependency dashboard lists what is pending. Security updates do not wait. The Føhn packages (`studiometa/foehn*` and `@studiometa/foehn-*`) update together in one pull request, because each requires the others at the same exact version.

## Deploy

After the new code is on the server, with `composer install --no-dev` and `npm ci && npm run build` done, run the release step on the site:

```bash
vendor/bin/wp foehn deploy --warm
```

WP-CLI is a dependency of the project (`wp-cli/wp-cli-bundle`): deploy scripts run `vendor/bin/wp`, at the version of `composer.lock`.

It runs these steps in this order, and stops at the first one that fails:

```bash
wp foehn salts:generate --yes          # the security keys .env does not set yet; keeps the others
wp core update-db                      # the database upgrade of a new WordPress version
wp foehn migrate --force               # the migrations this site has not run; exit 1 when one fails
wp foehn discovery:clear               # the discovery cache of the previous release
wp foehn cache:clear                   # the pages of the previous release
wp foehn cache:warm --sync             # render the sitemap again, so the first visitors get cached pages (--warm)
wp foehn verify --profile=production   # exit 1 on unsafe configuration or on a pending migration
```

`vendor/bin/wp foehn deploy --dry-run` lists the steps. WordPress must be installed: check `vendor/bin/wp core is-installed` first on a new server.

See [Deployment](https://studiometa.github.io/foehn-framework/guide/starter-theme#deployment) for the full list, and the [deploy script of the demo](https://github.com/studiometa/foehn-framework/blob/main/packages/demo/config/forge/deploy.sh) for a worked example.

A change to the data that a release needs, such as a renamed meta key or a moved option, goes in a migration in `theme/app/Migrations/`, not in a command you run by hand on the server. `ddev wp foehn make:migration rename-event-date` writes one. See [Migrations](https://studiometa.github.io/foehn-framework/guide/migrations).

## Layers

The starter requires two layer packages, at the exact version of Føhn. `studiometa/foehn-base` requires Føhn, the installer, the scaffold plugin, WP-CLI and `composer/installers`. `studiometa/foehn-base-dev`, in `require-dev`, requires Pest, Mago and the WordPress stubs.

The two packages also ship files, and [`studiometa/foehn-scaffold`](https://studiometa.github.io/foehn-framework/guide/scaffold) writes them on each `composer install` and `composer update`: `config/nginx/`, `config/wordpress.production.config.php`, `wp-cli.yml`, `phpunit.xml`, `mago.toml`, `mago-foehn.toml` and `tests/php/` (`Pest.php`, `bootstrap.php`, `stubs.php`). Commit them. Do not change `config/nginx/*.conf`, `mago-foehn.toml`, `tests/php/Pest.php` and `tests/php/bootstrap.php`: the next Composer run writes them again. Add lines to them in `config/scaffold/<path>.append`. `composer foehn:scaffold --check` exits with `1` when a file is not in the state that the packages ask for.

Keep the lines of `studiometa/foehn`, `studiometa/foehn-installer` and `studiometa/foehn-scaffold` in `composer.json`: without them, a prerelease of Føhn does not install. See [Layers](https://studiometa.github.io/foehn-framework/guide/starter-theme#layers).

## Tests

```bash
composer analyse         # Mago static analysis of theme/app, with no baseline
composer lint            # Mago lint, format check and the conventions of Føhn (`composer fix` corrects the first two)
composer test            # unit tests, against WordPress function stubs
composer test:smoke      # the site in a started ddev: wp foehn smoke, active theme
./tests/smoke/run.sh     # the site in a started ddev: wp foehn smoke, discovery cache, assets, password form
ddev wp foehn smoke      # request the pages Føhn finds, fail on a server error or a PHP warning
```

The unit tests pass even when WordPress cannot boot, because they run against function stubs. The smoke tests ask the real site. `wp foehn smoke` requests the pages that Føhn finds (home page, archives, one post of each post type, one term of each taxonomy, the routes of the theme) and fails when a page returns a status of 500 or more or when PHP recorded a warning, shown on the page or not. To accept a known error for a time, add its fingerprint and a reason to `smoke-known-errors.json`. Add a test to `tests/smoke/` for each page that `wp foehn smoke` does not find, such as a URL with a parameter. See [Smoke](https://studiometa.github.io/foehn-framework/guide/cli-diagnostics#smoke).

`composer analyse` reads `mago.toml`. It checks `theme/app/` against the code in `vendor/`, with the WordPress stubs of `php-stubs/wordpress-stubs`. After `composer update`, it lists each class that uses a Føhn class, interface or method that the update removed or changed. To read the plugins of the site too, add `web/wp-content/plugins` to `includes`.

## License

MIT
