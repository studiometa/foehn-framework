# Foehn Demo

Every feature [Føhn](https://github.com/studiometa/foehn-framework) ships, in one working WordPress theme — and a site worth looking at rather than a gallery of switched-on options.

It is a photographer's portfolio: a homepage, an index of six series, a page per series and an about page, set in a Swiss idiom of two colours, one grotesque and a twelve-column grid. Every attribute the framework ships is used because the site needed it, which is the only honest way to demonstrate a framework.

This is the reference project, not the one to start from. It exists to be read, to be poked at, and to be tested: the framework's end-to-end and browser suites run against it, so every attribute here is exercised against a real WordPress rather than against function stubs.

The database and the photographs are committed — see [`database/`](database/README.md) — so `./database/restore.sh` puts the whole site up in one step.

**Starting a project?** Use [`studiometa/foehn-starter`](https://github.com/studiometa/foehn-starter), which is the same theme with the demonstrations taken out.

> **Note**
> This package is part of the [Føhn Framework](https://github.com/studiometa/foehn-framework) monorepo.
> Please report issues and submit pull requests in the [main repository](https://github.com/studiometa/foehn-framework).

## Running it

```bash
composer create-project studiometa/foehn-demo foehn-demo
cd foehn-demo
ddev start
```

DDEV starts PHP 8.5, MariaDB and nginx, copies `.env.example` to `.env`, runs `composer install` (which generates `web/`, the symlinks and `wp-config.php`), installs WordPress with `admin` / `admin`, and activates the theme.

```bash
ddev launch              # the site
ddev launch /wp/wp-admin # the admin
```

### Use the monorepo packages

A normal demo install uses the released `studiometa/foehn` packages. To run the demo on the packages of this monorepo, install the dependencies on the host before the first `ddev start`, as CI does. DDEV mounts `packages/demo` without its sibling packages, so Composer in the container cannot read `../foehn`. You need PHP 8.5 and Composer on the host. From `packages/demo`:

```bash
cp composer.json composer.monorepo.json
version="$(node -p 'require("../../package.json").version')"
for package in foehn:foehn foehn-installer:installer foehn-acf:acf foehn-places:places foehn-search:search; do
  COMPOSER=composer.monorepo.json composer config "repositories.${package%%:*}" \
    "{\"type\":\"path\",\"url\":\"../${package##*:}\",\"options\":{\"symlink\":false,\"versions\":{\"studiometa/${package%%:*}\":\"$version\"}}}"
done
COMPOSER=composer.monorepo.json composer update
ddev start
```

`composer.monorepo.json` and its lock file are ignored. Each path repository gives its package the version the demo pins, the version of the root `package.json`: `studiometa/foehn-acf` requires that exact framework version, which a `@dev` branch is not. The command is `composer update` and not `composer install`, so the dependencies always come from the current `composer.json` and packages, never from a lock file of an earlier run. `ddev start` finds `vendor/` and does not run Composer. Run all the commands again when `composer.json` or the dependencies of a package change.

Composer copies the packages into `vendor/` (`symlink: false`), because a symlink would point outside the directory that DDEV mounts. After a change to the source of a package, copy it again. This also regenerates `web/` and clears the discovery cache:

```bash
COMPOSER=composer.monorepo.json composer reinstall 'studiometa/foehn*'
```

### Seeded content

`wp foehn seed` writes the whole site in English and in French, with Polylang: thirty photographs, six projects, three testimonials, nine venues, the Home, About, Journal and Legal pages, three journal posts in the Notes category, the menus of each language and the theme settings. The journal post "Contact sheets for the studio" and its translation "Planches contact pour l’atelier" are protected by the password `foehn`. The draft page "Accessibility draft" has accessibility issues on purpose: open it and click Publish to see the Accessibility panel and the refused publication.

## Where it runs

It is up at **<https://foehn-demo.ikko.dev>**, so the site can be looked at without installing anything.

Laravel Forge serves it from server `1288103`, behind the Studio Meta load balancer. `config/forge/production/site.json` is the configuration of the site, and `config/forge/deploy.sh` is its deploy script. The photographs are in a Tigris bucket, served under the domain of the site.

Forge deploys the branch `main` of the mirror `studiometa/foehn-demo`. After each release, `.github/workflows/deploy-demo.yml` in the monorepo uploads the deploy script and starts the deploy. The script installs the release, builds the assets, runs the migrations, empties and warms the page cache, and runs `wp foehn verify --profile=production`.

## What is demonstrated where

The paths are relative to `packages/demo`. The links go to the guide.

| Feature                                                                                                                                     | Here                                                                                                                                                                                                                                                                                                  |
| ------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| [`#[AsPostType]`](https://studiometa.github.io/foehn-framework/api/as-post-type)                                                            | `theme/app/Models/Project.php`, `theme/app/Models/Testimonial.php`                                                                                                                                                                                                                                    |
| [`#[AsPostMeta]`](https://studiometa.github.io/foehn-framework/api/as-post-meta)                                                            | `theme/app/Models/Project.php` (`client`, `year`, `location`, `camera`, `capture_format`, `film`, `credits`, `prints`, `prints_email`, `prints_phone`, each but `camera` with a field of the Fields meta box), `theme/app/Models/Testimonial.php` (`author_name`, `author_role`, `company`, `rating`) |
| [`#[AsTaxonomy]`](https://studiometa.github.io/foehn-framework/api/as-taxonomy)                                                             | `theme/app/Taxonomies/ProjectCategory.php` (`/series/<slug>/`), `theme/app/Taxonomies/ProjectTag.php` (`/project-tags/<slug>/`)                                                                                                                                                                       |
| [`#[AsTimberModel]`](https://studiometa.github.io/foehn-framework/api/as-timber-model)                                                      | `theme/app/Models/Photograph.php`, the class of every attachment                                                                                                                                                                                                                                      |
| [Model queries](https://studiometa.github.io/foehn-framework/guide/querying-posts)                                                          | `Project::query()`, `Project::count()` and `Project::all()` in `theme/app/Controllers/FrontPageController.php` and `theme/app/Rest/`                                                                                                                                                                  |
| [`#[AsBlock]`](https://studiometa.github.io/foehn-framework/api/as-block)                                                                   | `theme/app/Blocks/`: hero, section (a container), callout, facts and fact (`parent`), FAQ and FAQ question, related projects (`posts`), press kit (`file`)                                                                                                                                            |
| [Interactive blocks](https://studiometa.github.io/foehn-framework/guide/native-blocks#interactive-blocks)                                   | `theme/app/Blocks/ContactSheetBlock.php` and `theme/templates/blocks/contact-sheet.twig`, with the `wp_*` Twig helpers                                                                                                                                                                                |
| [`#[AsBlockCategory]`](https://studiometa.github.io/foehn-framework/api/as-block-category)                                                  | `theme/app/Blocks/BlockCategories.php`                                                                                                                                                                                                                                                                |
| [`#[AsBlockPattern]`](https://studiometa.github.io/foehn-framework/api/as-block-pattern)                                                    | `theme/app/Patterns/CommissionPattern.php`, on the About page                                                                                                                                                                                                                                         |
| [`#[AsBlockBinding]`](https://studiometa.github.io/foehn-framework/api/as-block-binding)                                                    | `theme/app/Bindings/ReadingTime.php`; each project also binds its `camera` meta through `core/post-meta`                                                                                                                                                                                              |
| [Pre-publish accessibility checks](https://studiometa.github.io/foehn-framework/guide/block-editor#accessibility-checks-before-publication) | `theme/app/prepublish-checks.config.php`; the `image`, `gallery` and `headingLevel` controls in `theme/app/Blocks/`; the "Accessibility draft" page of `theme/app/Seeders/PageSeeder.php`                                                                                                             |
| [`#[AsShortcode]`](https://studiometa.github.io/foehn-framework/api/as-shortcode)                                                           | `theme/app/Shortcodes/EditionShortcode.php`, on the About page                                                                                                                                                                                                                                        |
| [`#[AsSettingsPage]`](https://studiometa.github.io/foehn-framework/api/as-settings-page)                                                    | `theme/app/Settings/ThemeSettings.php`, with native fields: the banner and the page size                                                                                                                                                                                                              |
| [Polylang](https://studiometa.github.io/foehn-framework/guide/polylang)                                                                     | `languages()` in `theme/templates/components/header.twig`, a translatable banner in `ThemeSettings.php`, `theme/app/Seeders/LanguageSeeder.php` and the translations of every seeder, the menus of each language in `MenuSeeder.php`, the theme strings in `theme/languages/`                         |
| [`#[AsCustomizerSection]`](https://studiometa.github.io/foehn-framework/api/as-customizer-section)                                          | `theme/app/Settings/StudioSettings.php`, a Studio section for the footer details, and `IdentitySettings.php`, a field in Site Identity                                                                                                                                                                |
| [Maintenance page](https://github.com/studiometa/foehn-framework/tree/main/packages/installer#maintenance-page)                             | `theme/maintenance.php`, which the installer's drop-in prints with a 503 during `wp maintenance-mode activate`                                                                                                                                                                                        |
| [`#[AsRewriteRule]`](https://studiometa.github.io/foehn-framework/api/as-rewrite-rule)                                                      | `theme/app/Routes/HealthCheckRoute.php`: `GET /_health`                                                                                                                                                                                                                                               |
| [`#[AsRestRoute]`](https://studiometa.github.io/foehn-framework/api/as-rest-route)                                                          | `theme/app/Rest/ProjectsApi.php`: `GET /wp-json/demo/v1/projects`, and a drafts route with its own permission method                                                                                                                                                                                  |
| [`#[AsTemplateController]`](https://studiometa.github.io/foehn-framework/api/as-template-controller)                                        | `theme/app/Controllers/`: front page, archives, single posts and projects, pages, search, 404                                                                                                                                                                                                         |
| [`#[AsContextProvider]`](https://studiometa.github.io/foehn-framework/api/as-context-provider)                                              | `theme/app/ContextProviders/GlobalContextProvider.php`                                                                                                                                                                                                                                                |
| [`#[AsJsonLd]`](https://studiometa.github.io/foehn-framework/guide/json-ld) and `JsonLd::add()`                                             | `theme/app/JsonLd/ProjectJsonLd.php`: a `CreativeWorkSeries` on each project page; `theme/app/Blocks/FaqBlock.php`: a `FAQPage` from the FAQ on the About page                                                                                                                                        |
| [`#[AsTwigExtension]`](https://studiometa.github.io/foehn-framework/api/as-twig-extension)                                                  | `theme/app/Twig/PortfolioExtension.php`: a `plural` filter                                                                                                                                                                                                                                            |
| [Twig helpers](https://studiometa.github.io/foehn-framework/guide/twig-extensions#built-in-extensions)                                      | `html_classes()`, `html_styles()` and `{% html_element %}` in `theme/templates/blocks/`; `video_embed()` in `pages/single-project.twig`                                                                                                                                                               |
| [Query filters](https://studiometa.github.io/foehn-framework/guide/query-filters)                                                           | `theme/app/query-filters.config.php`, the filter form and its chips in `sections/project-filters.twig`, the search in `pages/search.twig`                                                                                                                                                             |
| [Search](https://studiometa.github.io/foehn-framework/guide/search)                                                                         | `theme/app/Search/` (projects, journal posts, pages and venues) and `theme/app/search.config.php`; the groups and the post type facet in `pages/search.twig`; the suggestions in `theme/assets/js/components/SearchSuggestions.js`                                                                    |
| [Section rendering](https://studiometa.github.io/foehn-framework/guide/section-rendering)                                                   | AJAX pagination in `theme/templates/sections/project-index.twig`; lazy loading in `theme/templates/sections/testimonials.twig`                                                                                                                                                                        |
| [Page cache](https://studiometa.github.io/foehn-framework/guide/page-cache)                                                                 | `theme/app/page-cache.config.php`: keyed filters, `cacheControl`, `responseHeaders`, `warmAfterPurge`; bucket storage in `examples/`                                                                                                                                                                  |
| [Object cache with tags](https://studiometa.github.io/foehn-framework/guide/caching)                                                        | `theme/app/Controllers/FrontPageController.php`, flushed by `theme/app/Hooks/ProjectCacheHooks.php`                                                                                                                                                                                                   |
| [`#[AsImageSize]`](https://studiometa.github.io/foehn-framework/api/as-image-size)                                                          | `theme/app/ImageSizes/`: the `card` size, made at upload; the smoke test checks that it goes to the bucket                                                                                                                                                                                            |
| [Image transforms](https://studiometa.github.io/foehn-framework/guide/images)                                                               | `GlideTransformer` in `theme/app/image.config.php`; `FigureGlide` with `figure_glide_attr()` in `components/photograph.twig`, `components/card-project.twig`, `blocks/contact-sheet.twig` and `blocks/callout.twig`; `image_sources()` in `blocks/hero.twig`; `ContentImageHooks` in posts            |
| [`#[AsMenu]`](https://studiometa.github.io/foehn-framework/api/as-menu)                                                                     | `theme/app/Menus/`                                                                                                                                                                                                                                                                                    |
| [`#[AsAction]`](https://studiometa.github.io/foehn-framework/api/as-action) / `#[AsFilter]`                                                 | `theme/app/Hooks/`                                                                                                                                                                                                                                                                                    |
| [`#[AsJob]` and `dispatch()`](https://studiometa.github.io/foehn-framework/api/helpers#dispatch)                                            | `theme/app/Jobs/MeasurePlaceholderColorHandler.php`, dispatched by `theme/app/Hooks/PlaceholderColorHooks.php` when an image is uploaded, and by `theme/app/Migrations/MeasurePlaceholderColors.php` for the older images                                                                             |
| [`#[AsCron]`](https://studiometa.github.io/foehn-framework/guide/cron)                                                                      | `theme/app/Jobs/FlushPageCacheAtNewYear.php` (`0 0 1 1 *`, in the site timezone)                                                                                                                                                                                                                      |
| [Error reporting](https://studiometa.github.io/foehn-framework/guide/error-reporting)                                                       | `theme/app/Reporters/LogReporter.php` writes each reported exception to the PHP log. `theme/app/Jobs/MeasurePlaceholderColorHandler.php` calls `report()` when the copy of an image does not load, with `CopyNotLoaded`, which gives its own context                                                  |
| [`#[AsCliCommand]`](https://studiometa.github.io/foehn-framework/api/as-cli-command)                                                        | `theme/app/Console/`: `wp app projects:stats`, and `wp app projects:reorder`, which declares `writes: true`                                                                                                                                                                                           |
| [`#[AsSeeder]`](https://studiometa.github.io/foehn-framework/guide/seeders)                                                                 | `theme/app/Seeders/`: the whole site, written by `wp foehn seed`                                                                                                                                                                                                                                      |
| [Migrations](https://studiometa.github.io/foehn-framework/guide/migrations)                                                                 | `theme/app/Migrations/AddFrenchTranslation.php` and `MeasurePlaceholderColors.php`, run by `wp foehn migrate --force` in `config/forge/deploy.sh`                                                                                                                                                     |
| [Arrayable DTOs](https://studiometa.github.io/foehn-framework/guide/arrayable-dtos)                                                         | `theme/app/Data/HeroContext.php`                                                                                                                                                                                                                                                                      |
| [`#[AsAcfFieldGroup]`](https://studiometa.github.io/foehn-framework/api/as-acf-field-group)                                                 | `theme/app/Fields/ProjectPressFields.php`, with the `ButtonLinkBuilder` fragment, filled by `theme/app/Seeders/PressSeeder.php`                                                                                                                                                                       |
| [Opt-in hooks](https://studiometa.github.io/foehn-framework/guide/hooks)                                                                    | `theme/app/foehn.config.php`: cleanup, security headers, REST and file editor hardening, uploads, image cache                                                                                                                                                                                         |
| [Config files per environment](https://studiometa.github.io/foehn-framework/guide/configuration#per-environment-files)                      | `theme/app/foehn.local.config.php`, `errors.local.config.php` and `trace.local.config.php`; the footer prints `Env::get()`                                                                                                                                                                            |
| [Uploads in a bucket](https://studiometa.github.io/foehn-framework/guide/uploads)                                                           | `S3UploadsEndpoint` in `theme/app/foehn.config.php`, RustFS in `.ddev/docker-compose.rustfs.yaml`, a Tigris bucket in production                                                                                                                                                                      |
| [Assets](https://studiometa.github.io/foehn-framework/guide/assets)                                                                         | `vite.config.js`, a js-toolkit component in `theme/assets/js/components/CopyLink.js`, a `@ui` accordion in `blocks/faq.twig`                                                                                                                                                                          |
| [Public files](https://studiometa.github.io/foehn-framework/guide/public-files)                                                             | `public/`: `robots.txt`, `favicon.ico`, `.well-known/security.txt`                                                                                                                                                                                                                                    |
| [Database export](https://studiometa.github.io/foehn-framework/guide/database-export)                                                       | `theme/app/db-export.config.php`, which makes `database/demo.sql.gz`                                                                                                                                                                                                                                  |
| [Verification](https://studiometa.github.io/foehn-framework/guide/verification)                                                             | `wp foehn verify --profile=production` after each deploy, in `config/forge/deploy.sh`                                                                                                                                                                                                                 |
| [AI agents](https://studiometa.github.io/foehn-framework/guide/ai-agents)                                                                   | The block of `wp foehn agents-md` in `AGENTS.md`                                                                                                                                                                                                                                                      |

The theme's namespace is `Demo\` rather than `App\`. Do not copy that part: the starter and your own project use `App\`.

Uploads are offloaded to object storage, because `web/wp-content/uploads/` is the one directory a generated web root does not make disposable. `humanmade/s3-uploads` does the offloading and RustFS stands in for the bucket, as a ddev service in `.ddev/docker-compose.rustfs.yaml` — so the whole path runs with no credentials, no network and no bill. See [the guide](https://studiometa.github.io/foehn-framework/guide/uploads).

`GlideTransformer` sizes every image of the theme from the original. The plates of a project page crop to 3:4 standing and 3:2 lying down, the homepage cards to 4:3, the contact sheet to squares: a size registered with `#[AsImageSize]` is one shape, and a size registered today applies to nothing already uploaded. Each of these images is the `Figure` of `studiometa/ui` with `figure_glide_attr()`, which mounts `FigureGlide`: the browser measures the image and asks Glide for that size, with `fit=crop`, on the grid of `GlideConfig`. The box of each image has its ratio in CSS, so the page does not move when the file loads. The hero of the About page is eager, and the browser must select its file before any script runs: `blocks/hero.twig` renders the `Figure` with the `src`, `srcset` and `sizes` of `image_sources()`, from Glide URLs at five widths. The first plate of a project and the photograph at the top of a post or a page are eager too: `photograph.twig` gives them the `srcset` of `image_sources()`, cropped to the plate, and the browser downloads one file. Measured here, a transform is 356ms the first time and 24ms every time after, because `.ddev/nginx/image-cache.conf` serves the cached result from the nginx cache, or from the bucket the first time, and WordPress never boots. See [the guide](https://studiometa.github.io/foehn-framework/guide/images).

ACF runs on the free plugin, `wpackagist-plugin/advanced-custom-fields`, which CI can install. `theme/app/Fields/ProjectPressFields.php` is a `#[AsAcfFieldGroup]` on projects, with the `ButtonLinkBuilder` fragment of [`studiometa/foehn-acf`](https://github.com/studiometa/foehn-acf), and a project page prints its press quote. ACF blocks and options pages need ACF Pro, so they are not here.

The cron jobs, the jobs and the warm-up of the page cache run on Action Scheduler, from the plugin `wpackagist-plugin/action-scheduler`. ddev and the image entrypoint activate it. Without it, Føhn schedules nothing and dispatches nothing. Locally, `DISABLE_WP_CRON` is on and nothing runs the real cron: run `ddev wp cron event run --due-now` or `ddev wp action-scheduler run` to run what is due.

The site is in English and French with Polylang, from the plugin `wpackagist-plugin/polylang`. ddev and the image entrypoint activate it. `LanguageSeeder` runs first: it adds the two languages and makes the projects, the testimonials, the venues and their taxonomies translatable. Each other seeder writes its content in English and in French and links the two with `pll_save_post_translations()` and `pll_save_term_translations()` (see `theme/app/Seeders/Translations.php`), so the switcher of every page links its translation. The French site is under `/fr/`: `/fr/a-propos/`, `/fr/carnet/` (the journal), `/fr/projects/`, `/fr/venues/`. Free Polylang does not share a slug between two languages, so a French post whose title is the same as the English one has the English slug with `-fr` (`/fr/projects/osaka-fr/`). Each language has its own header, footer and legal menus, and the tagline is a Polylang string. The banner text is a translatable setting: Appearance > Theme settings edits the language selected in the admin bar. The draft page "Accessibility draft" is in English only.

The theme strings use the `demo-theme` text domain: `__()` and `_n()` in PHP and in Twig, and the `plural` filter. `ThemeHooks` loads `theme/languages/<locale>.mo`, and Polylang sets the locale of each page. After a change to a string, run `ddev exec theme/languages/update.sh`: it writes `demo-theme.pot` from the PHP classes (WP-CLI) and from the Twig templates (xgettext), merges the new strings into `fr_FR.po` and compiles `fr_FR.mo`. Translate the new strings in `fr_FR.po`, then run it again. The templates of `studiometa/foehn-places` and the placeholder of a lazy section use the text domains of their packages, `foehn-places` and `foehn`: each package ships its French translation and loads it, so `/fr/venues/` shows "8 lieux", "Liste" and "Carte" with nothing in the theme. The script leaves these strings out of `demo-theme.pot`.

## Try the CLI

Run these from `packages/demo` with ddev started.

```bash
ddev wp app projects:stats                 # a command of the project, under `wp app`
ddev wp app projects:reorder --dry-run     # a command that writes, without writing
ddev wp foehn seed --dry-run               # the seeders, in their order
ddev wp foehn migrate:status               # the migrations, run or pending
ddev wp foehn inspect                      # what discovery found: post types, blocks, routes, commands
ddev wp foehn inspect templates            # each template, with its controller and a sample URL
ddev wp foehn cache:status                 # the page cache: on or off here, and why
ddev wp action-scheduler action list --group=demo   # the cron jobs and the queued jobs
ddev wp foehn db:export demo.sql.gz        # an anonymized copy of the database
```

`projects:reorder` declares `writes: true`. In production, it stops and says why, unless you add `--dry-run` or `--force`. Try it with `ddev exec 'WP_ENVIRONMENT_TYPE=production wp app projects:reorder'`.

## Debugging

The demo runs in the `local` environment, so the `local` files of `theme/app/` replace their shared files: `foehn.local.config.php` turns on `debug`, `errors.local.config.php` turns on `recordErrors` and `trace.local.config.php` turns on `traceRequests`. Each file changes its own config only. `recordBrowserErrors` in `errors.config.php` is on in every environment, production included: open a page with `?foehn-browser-error`, switch tab, and the collector sends the error it throws.

```bash
ddev wp foehn inspect problems             # the classes discovery skipped, with the reason and the fix
ddev wp foehn errors                       # the last PHP errors, with the template, controller and view
ddev wp foehn errors --browser             # the JavaScript errors of the pages: the collector, and the Vite log
ddev wp foehn errors --browser --group     # the same, one issue per fingerprint, by count
curl -skI https://foehn-demo.ddev.site/about/ | grep -i x-foehn-trace
ddev wp foehn trace <id>                   # that request: template hierarchy, controller, views, queries
ddev wp foehn log                          # the WordPress debug log, grouped
ddev wp foehn verify --profile=production  # the release gate; here, the environment checks fail on purpose
```

In the admin, the **Føhn** page shows the environment, the page cache, its last purge and the last real cron run, with a button to clear the cache. The **Føhn Cache** menu of the admin bar clears the page you are on. The page cache runs in production only: to watch it in ddev, run `./tests/smoke/page-cache-bucket.sh`, or add a `theme/app/page-cache.local.config.php` with `environments: ['local']`.

## Tests

```bash
composer test:demo                # the PHP suite, from the monorepo root
npm run -w @studiometa/foehn-demo test:run   # browser tests
./tests/smoke/run.sh              # against a started ddev
./tests/smoke/page-cache-bucket.sh # the page cache in the RustFS bucket, from examples/
```

`tests/smoke/` is the important one. The PHP suite runs against WordPress function stubs, so a discovery that registers nothing at all still passes it — on 2026-08-19 that was 1409 passing tests and a fatal error on every front-end page. The smoke test drives real requests against a real WordPress and asserts inside it, and CI runs it twice: on a cold discovery cache and again on a warm one. `page-cache-bucket.sh` turns bucket storage on for its run with `examples/page-cache.production.config.php`, edits a project to check the purge, and puts the demo back when it ends.

Every assertion in there was checked to fail when its feature is removed. An assertion that cannot fail is worse than none.

## License

MIT
