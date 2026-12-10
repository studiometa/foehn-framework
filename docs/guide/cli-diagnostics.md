# Diagnostic Commands

When a page fails or shows the wrong content, you need to know what the project declares and what the site recorded. These commands only read: they show the declarations, the errors, the debug log and what a request ran. `smoke` also requests the pages of the site, as an anonymous visitor. They are safe on a production server, and each one has a JSON format for a coding agent.

| Command                          | What it reads                                                                 |
| -------------------------------- | ----------------------------------------------------------------------------- |
| [`inspect`](#project-inspection) | What the project declares, from discovery                                     |
| [`verify`](#verification)        | A release gate: the diagnostics of an update, or the production configuration |
| [`errors`](#errors)              | The errors that Føhn recorded, and the JavaScript errors of the pages         |
| [`log`](#debug-log)              | The debug log of WordPress                                                    |
| [`trace`](#request-trace)        | What a front-end request ran                                                  |
| [`smoke`](#smoke)                | The pages Føhn finds, and the PHP errors each one records                     |

## Project Inspection

```bash
# What the project declares, by name: a summary to read whole
wp foehn inspect

# Some sections in full, as JSON for a program or a coding agent
wp foehn inspect post-types templates menus --format=json

# Every section in full
wp foehn inspect --all --format=json
```

`inspect` reports the project model from what discovery found. It reads the attributes the code declares, so it registers nothing and writes nothing. Run it before you write code in a project you do not know.

With no section, `inspect` prints a summary: each section with the names of its rows (post type names, WordPress templates, Twig views, menu locations, command names…). It is short enough to read whole. It starts with `problems`; `wp foehn inspect problems` gives the reason and the fix of each one (see [Problems and Errors](/guide/troubleshooting)). Name one or more sections to print them in full, or pass `--all` for every section. `--all` cannot be combined with section names.

| Section             | What it lists                                                                                                                                                                |
| ------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `problems`          | What will not register: the classes discovery skipped, the type links that point at nothing, and the migrations that share a name, with the fix                              |
| `post-types`        | Post types: the Timber model class, the arguments of `#[AsPostType]`, the taxonomies and the `#[AsPostMeta]` fields                                                          |
| `taxonomies`        | Taxonomies: the Timber model class, the arguments of `#[AsTaxonomy]`, the post types and the term meta fields                                                                |
| `settings`          | `#[AsSettingsPage]` pages, `#[AsCustomizerSection]` sections, the admin screen of each, and the options they store: option name, type, label, control, default and sanitizer |
| `blocks`            | `#[AsBlock]` blocks: name, title, class, category, and each attribute with its type, default and allowed values                                                              |
| `patterns`          | `#[AsBlockPattern]` patterns: name, title, class and Twig template                                                                                                           |
| `bindings`          | `#[AsBlockBinding]` sources: name, label, class and the block context they use                                                                                               |
| `templates`         | Each WordPress template a controller claims: the controller that renders it, a URL to test it with, and its context keys                                                     |
| `views`             | Each Twig file of the theme: the context providers its view name matches, and its context keys                                                                               |
| `context-providers` | Context providers, the view names they match, and the keys each one adds                                                                                                     |
| `menus`             | Menu locations and the Twig variable of each one (`menus.<location>`)                                                                                                        |
| `image-sizes`       | Image sizes, with the name WordPress registers them under                                                                                                                    |
| `rewrite-rules`     | `#[AsRewriteRule]` rules: regex, query, query vars and class                                                                                                                 |
| `rest-routes`       | `#[AsRestRoute]` routes: path, HTTP method, permission and handler method                                                                                                    |
| `cli-commands`      | Every WP-CLI command that discovery registered, with the full line that runs it: `wp app <name>`, `wp foehn <name>`, `wp foehn-acf <name>`                                   |
| `seeders`           | `#[AsSeeder]` seeders, in the order `wp foehn seed` runs them: class, order and description                                                                                  |
| `migrations`        | Migrations, in the order `wp foehn migrate` runs them: name, class, and `run` with the time it ran on this site, or `pending`                                                |
| `plugins`           | Active, network-activated and must-use plugins, with their versions                                                                                                          |
| `theme-supports`    | Every `add_theme_support()` feature, with its arguments                                                                                                                      |
| `vite`              | The entry points of the theme build (`dist/.vite/manifest.json`), and the dev server URL while `npm run dev` runs                                                            |

A post type or taxonomy that Føhn does not register, such as `post`, `category` or a plugin's post type, is listed when a `#[AsTimberModel]` maps it to a class or a `#[AsPostMeta]` names it as its subtype. Its `declared` field is then `false`, `model` is `null` when no Timber model maps it, and the arguments only the registering code knows are `null`. A `#[AsPostMeta]` field with no subtype applies to every post type or taxonomy, so it is listed on each of them.

### Where content is stored

Three sections say where content goes, so you can write it with core WP-CLI commands instead of guessing keys:

- `post-types` and `taxonomies`: each `#[AsPostMeta]` field gives its `key`, `type`, `default` and `single` (`false` means one row per value). Write it with `wp post meta update <id> <key> <value>` or `wp term meta update`.
- `settings`: each page or section gives its `screen`, the admin URL that edits it. Each setting gives its `option` name, `type`, `label`, `control`, `default` and `sanitize` callback. Write it with `wp option update <option> <value>`. Every setting has a sanitizer: the one the page declares (`sanitizeDeclared: true`) or the one its control implies, such as `sanitize_text_field` for a text field. Føhn calls `register_setting()` on `init`, and WP-CLI fires `init` before it runs a command, so `wp option update` saves through the same sanitizer as the admin form and the Customizer (`sanitizeOnWpCli: true`). A command run with `--skip-themes` does not load Føhn, and then no sanitizer runs.
- `blocks`: each attribute gives its `name`, `type`, `default` and `enum`, which is what a block comment such as `<!-- wp:theme/hero {"align":"center"} /-->` in `post_content` may hold. The editor-only keys (`control`, `label`, …) are left out.

### Template context

Two kinds of names meet in a template, and `inspect` reports them apart:

- `templates` has one row per WordPress template a `#[AsTemplateController]` claims, such as `single-product` or `archive-*`. `controller` is the class that renders it. When several controllers claim the same template, the lowest `priority` wins (on a tie, the one discovered last), and `overridden` lists the others.
- `views` has one row per Twig file in the theme's template directories (`TimberConfig::templatesDir`), named as `render()` names it: `templates/pages/single.twig` is `pages/single`. A child theme's file replaces the parent's file with the same name.

Context providers match view names, not WordPress templates. Which view a controller renders is decided at runtime (the starter's `SingleController` renders the first of `pages/single-{post-type}-{slug}`, `pages/single-{post-type}` and `pages/single` that exists), so `inspect` does not link a template to a view.

Both sections give the Twig variables that can be known without rendering. What all rows share is given once, next to the rows, so the sections stay short:

```json
{
  "templates": {
    "base": [
      "body_class",
      "http_host",
      "menus",
      "post",
      "posts",
      "site",
      "theme",
      "user",
      "wp_title"
    ],
    "controllers": {
      "App\\Controllers\\TermController": { "priority": 10, "keys": ["children"], "partial": false }
    },
    "templates": [
      {
        "template": "taxonomy-*",
        "controller": "App\\Controllers\\TermController",
        "overridden": [],
        "request": ["term"]
      }
    ]
  },
  "views": {
    "base": [
      "body_class",
      "http_host",
      "menus",
      "post",
      "posts",
      "site",
      "theme",
      "user",
      "wp_title"
    ],
    "providers": {
      "App\\ContextProviders\\CardContextProvider": {
        "priority": 10,
        "keys": ["price_label"],
        "partial": false
      },
      "App\\ContextProviders\\GlobalContextProvider": {
        "priority": 10,
        "keys": ["current_year"],
        "partial": false
      }
    },
    "everyView": ["App\\ContextProviders\\GlobalContextProvider"],
    "views": [
      {
        "view": "components/card",
        "file": "templates/components/card.twig",
        "providers": ["App\\ContextProviders\\CardContextProvider"]
      },
      { "view": "pages/single", "file": "templates/pages/single.twig", "providers": [] }
    ]
  }
}
```

| Field                      | What it holds                                                                                                                                                                                                                                                                                                                                                                                                                                                                                               |
| -------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `base`                     | Keys that are always set: `post`, `posts`, `site`, `user`, the Timber global context (`theme`, `http_host`, `wp_title`, `body_class`), and `menus` when the project declares a `#[AsMenu]`. A value can be `null` (`post` on an archive, `user` for a visitor)                                                                                                                                                                                                                                              |
| `templates[].request`      | Keys that `Timber::context()` adds for the request that template answers, on top of `base`: `term` on a category, tag or taxonomy archive, `search_query` on `search`, `author` on `author`. A wildcard that reaches several kinds of request adds none                                                                                                                                                                                                                                                     |
| `controllers`, `providers` | Each controller that claims a template, and each provider that matches a view, by class: its `priority`, its `keys` and `partial`. `keys` are read from the source of the class: each literal `->with('key', …)` call in the class, its parent classes and their traits. A call can sit in a condition, so a key is not guaranteed at runtime. `partial` is `true` when the class also sets keys that only exist at runtime: `with($name, …)`, `merge()` or `withDto()`. Its `keys` list is then incomplete |
| `everyView`                | The providers on `*`, which match every view name, in the order they run. They are not repeated on the rows                                                                                                                                                                                                                                                                                                                                                                                                 |
| `views[].providers`        | The other providers whose pattern matches that view, in the order they run. With `everyView`, they run in `priority` order                                                                                                                                                                                                                                                                                                                                                                                  |

The tables give the same data: `base` and the providers in `everyView` with their keys are printed once above the rows, and each row shows the keys of its controller or of its own providers.

### Test URLs

Each row of `templates` gives `url`, a real URL of the site that renders that template, so you can check a controller after you change it. When no URL renders it, `url` is `null` and `noUrl` gives the reason. The table prints the reason in the `url` column.

`inspect` reads one sample request of each kind from WordPress, and names it as Føhn names the request (`single-{type}-{slug}`, then `single-{type}`, then `single`):

| Sample                                               | Template names                                                                  |
| ---------------------------------------------------- | ------------------------------------------------------------------------------- |
| The home URL                                         | `front-page`                                                                    |
| The posts page, when Settings > Reading sets one     | `home`                                                                          |
| A search for `test`                                  | `search`                                                                        |
| `/foehn-not-found/`                                  | `404`                                                                           |
| The newest published post of each public post type   | `single-…`, or `page-…` for a page that is not the front page or the posts page |
| The archive of each public post type that has one    | `archive-{type}`                                                                |
| The author and the month of the newest post          | `author`, `date`                                                                |
| The term with the most posts of each public taxonomy | `category-…`, `tag-…`, `taxonomy-…`                                             |

A template gets the first sample that it renders, not only one that its name matches: when `single-*` and `single` are both claimed, `single-*` takes every post (it claims `single-post-hello-world`, which comes before `single`), so `single` gets no URL and `noUrl` says `Its sample URLs render 'single-*' instead.` A name that Føhn gives to no request, such as `tax-*` (taxonomy archives are named `taxonomy-…`), gets `Føhn gives no request a template name like this.`

`inspect` reads one post of each type and one term of each taxonomy. A template that names a slug, such as `page-contact`, gets a URL only when that post is the newest one of its type; otherwise `noUrl` says `The newest published post of each type does not render it.`

`wp foehn trace <url>` then shows what the request ran. Reading the samples makes a few database queries and writes nothing.

Keys added elsewhere are not listed: a `timber/context` filter from a plugin, `ViewEngine::share()`, a helper class that a controller calls, and the keys a block's `compose()` returns. The controller's keys reach only the views it renders, and a Twig file included with `{% include %}` gets the context of the file that includes it.

With the `FULL` discovery cache, a class added after the cache was written is missing from the report until the next release changes the [fingerprint](/guide/discovery-cache#fingerprint), or until you run `wp foehn discovery:clear`.

JSON is printed on one line, without indentation. The full report has the section names as keys, also for one section, so a program reads `report["post-types"]` in all cases. Most sections are a list of rows; `templates`, `views` and `vite` are records that hold their rows (`templates`, `views`, `entries`) next to what the rows share. The summary has two keys: `summary`, an object with each section name as key and the list of its row names as value, and `commands`, the commands that print sections in full. An unknown section stops with an error that lists the valid names.

## Verification

```bash
# Fail a CI job when a WordPress or plugin update raised a diagnostic
wp foehn verify --profile=updates --output=build/foehn-verification.json

# Refuse to finish a deploy on unsafe production configuration
wp foehn verify --profile=production
```

Runs one named release gate and writes a deterministic JSON report. The profile is required and there is no flag to select individual checks.

| Option              | Default  | Effect                                                                                                                |
| ------------------- | -------- | --------------------------------------------------------------------------------------------------------------------- |
| `--profile=<name>`  | Required | `updates` for CI after a WordPress or plugin update, `production` for the deploy script                               |
| `--output=<path>`   | None     | Where to write the JSON report. Required for `updates`, optional for `production`. Written on a pass and on a failure |
| `--format=<format>` | `table`  | The terminal output only: `table` or `json`. Other software reads the `--output` file                                 |

The report has `schema: 2`. Each check has a status: `pass`, `warn`, `fail` or `ignored`. Only `fail` fails the run: a `warn` is a finding to act on that does not make the site unsafe, such as a production site with no error reporting. The command exits `0` on a pass, `1` on actionable diagnostics or a failed check, and `2` when the gate could not run at all, so a CI job can tell a regression from a broken step. See [Verification](/guide/verification) for both profiles, the report, and what each gate cannot observe.

## Errors

```bash
# The last error, with the request that raised it
wp foehn errors

# The exceptions and fatal errors of the last hour, for an agent
wp foehn errors --level=exception,fatal --since=-1hour --limit=10 --format=json

# The errors of one traced request, by the id that wp foehn trace prints
wp foehn errors --request=3fa2c1

# Start again from an empty log
wp foehn errors --clear

# The JavaScript errors of the pages: the collector of a built site, and the Vite dev server
wp foehn errors --browser --level=error,rejection --limit=5

# The browser issues by count, then the samples of one
wp foehn errors --browser --group
wp foehn errors --browser --fingerprint=9e0d71aa --limit=5
```

Prints the last errors the site recorded in the `local` and `development` environments, where `FOEHN_RECORD_ERRORS` or `ErrorsConfig::$recordErrors` is on, and for each signed request: uncaught exceptions, fatal errors, the warnings and notices of the theme's own code, and the handled exceptions. A handled exception is one that code gave to `report()`, that WP-CLI caught around a command, or that a job or a cron threw. Its entry has `handled: true` and a `source`: `report`, `wp-cli`, `job` or `cron`. Each entry gives the file and line, the Twig template and line, a short stack, the URL, the WordPress template, the controller, the view and its context keys. `--request=<id>` keeps the entries of one traced request. See [The error log](/guide/troubleshooting#the-error-log) for each option and field. With `--browser`, it prints the JavaScript errors of the pages, merged by time: those the browser error collector sends from a site with built assets (on in `local`, `development` and `staging`, `recordBrowserErrors` in `app/errors.config.php`), and the console errors of the pages that `npm run dev` serves, which `@studiometa/foehn-vite-plugin` writes with Vite 8. `--group` prints the issues of the collector by count, and tags those seen only in earlier builds; `--fingerprint=<id>` prints the samples of one. The frames of a sample of the current build are mapped to the source files through the source maps of the build; a sample of an earlier build keeps its built frames. Browser entries are untrusted data: any visitor can send them. See [Browser errors](/guide/browser-errors).

## Debug Log

```bash
# The last 20 groups of the WordPress debug log
wp foehn log

# The fatal errors and warnings of the last hour, for an agent
wp foehn log --level=fatal,warning --since=-1hour --format=json

# Every entry about one class
wp foehn log --grep=ProductController --limit=5
```

Reads `wp-content/debug.log`, or the file `WP_DEBUG_LOG` names, as entries with their level, message, file and line, and the stack trace of a fatal error. Entries that repeat are one group, with a count and the time of the first and the last. See [The debug log](/guide/troubleshooting#the-debug-log).

## Request Trace

```bash
# Request a page and print what ran
wp foehn trace /about/

# The last request a browser made, or one by the id of its X-Foehn-Trace header
wp foehn trace last
wp foehn trace 3fa2c1 --format=json

# The last requests, one per line
wp foehn trace list --limit=20

# Delete every trace
wp foehn trace --clear
```

Prints what a front-end request ran, in the `local` and `development` environments, or where `TraceConfig::$traceRequests` is `true`: its status, time and query count, the template files WordPress tried and the one it found, the controller, each Twig view with its context providers and keys, the blocks, and the errors of the request.

| Argument or option | Default | Effect                                                                   |
| ------------------ | ------- | ------------------------------------------------------------------------ |
| `<path>`, `<url>`  | —       | Request this page of the site, then print its trace                      |
| `last`             | Yes     | The trace of the last traced request, such as the page a browser loaded  |
| `<id>`             | —       | The trace of one request: the 6 characters of its `X-Foehn-Trace` header |
| `list`             | —       | The last traced requests, one per line                                   |
| `--limit=<n>`      | `10`    | With `list`, how many requests to print                                  |
| `--format=json`    | text    | Every field of the trace, and the full error entries of the request      |
| `--clear`          | Off     | Delete every trace                                                       |

See [Request Trace](/guide/request-trace).

## Smoke

```bash
# Request the pages of the site, and fail on a server error or a PHP warning
wp foehn smoke

# In a container, through its own web server, with a JSON report for CI
wp foehn smoke --url=http://localhost:8080 --output=smoke-report.json

# Fail on exceptions and fatal errors only
wp foehn smoke --fail-on=exception

# The URLs it would request, and the routes it skips
wp foehn smoke --dry-run
```

Requests the pages of the site over HTTP, then reads the PHP errors that each request recorded, shown on the page or not, in any environment. Use it after a deploy, or in the CI of a project after a dependency update (WordPress core, plugins, packages), before an automerge.

It requests, each URL once:

- the home page;
- the archive and the most recent published post of each public post type;
- one term of each public taxonomy;
- a URL of each template that a [template controller](/guide/template-controllers) claims, the one that [`wp foehn inspect`](#test-urls) gives: for example `/foehn-not-found/` for `404` and `/?s=test` for `search`;
- each `#[AsRewriteRule]` and each GET `#[AsRestRoute]` with no parameter.

A rewrite rule or a REST route with a parameter is skipped, with a message: the command cannot choose a value for it. A template that no sample URL renders is skipped too, with the reason that `wp foehn inspect` gives. Add a test of your own for these URLs.

Each request is [signed](/guide/request-trace#signed-requests) with the `X-Foehn-Smoke` header, so the site traces it, records its errors even where error recording is off, and does not serve it from the page cache. The command reads the errors of each request in the [error log](/guide/troubleshooting#the-error-log), by the id in its `X-Foehn-Request-Id` header. Run it where the error log is: on the server of the site, or in its container. The site and the command must have the same `AUTH_KEY` and `AUTH_SALT`.

| Option              | Default   | Effect                                                                                                                        |
| ------------------- | --------- | ----------------------------------------------------------------------------------------------------------------------------- |
| `--url=<base>`      | —         | The scheme, host and port of each request: the URL of the site in its container, for example. The path of each URL stays      |
| `--output=<path>`   | —         | Write a JSON report to this file, for CI                                                                                      |
| `--fail-on=<level>` | `warning` | The lowest level that fails: `deprecated`, `notice`, `warning`, `exception` or `fatal`. `exception` and `fatal` have one rank |
| `--dry-run`         | Off       | Print the URLs and the skipped routes, and request nothing                                                                    |

It prints one line per URL, with the status, the time and the errors of the request:

```
ok   200    84 ms  https://acme.test/
FAIL 200   112 ms  https://acme.test/products/lamp/  1 error
     warning E_WARNING: Undefined variable $price · theme/app/Controllers/ProductController.php:24 · fingerprint 3fa2c1b4
ok   404    61 ms  https://acme.test/foehn-not-found/
skip REST route /acme/v1/products/(?P<id>\d+): the route has a parameter
```

It exits with `1` when a URL returns a status of 500 or more, when a response has no `X-Foehn-Request-Id` header (the site did not run the request, or did not accept the signature), or when a request recorded an error at or above `--fail-on`. A deprecation and a notice are reported, and do not fail with the default. A status of 404 does not fail.

### Known errors

To accept an error for a time, such as a warning of a plugin that its next release fixes, add it to `smoke-known-errors.json` at the root of the project, with its fingerprint and the reason:

```json
[{ "fingerprint": "3fa2c1b4", "reason": "Acme Forms warns on PHP 8.5. Fixed in 2.4." }]
```

The command reports a known error with its reason, and does not fail on it. It also reports each entry that matched no error, so you can remove it and keep the list short. The fingerprint is the one that `wp foehn smoke` and `wp foehn errors --format=json` print.

### The JSON report

`--output` writes an object with `failOn`, `failed`, `urls`, `skipped` and `unusedKnownErrors`. Each item of `urls` has `url`, `source` (why the command requested it), `status`, `timeMs`, `requestId`, `problem`, `failed` and `errors`. Each error has `level`, `type`, `message`, `file`, `line`, `fingerprint`, `known` (the reason, or `null`) and `fails`.
