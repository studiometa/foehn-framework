# Problems and Errors

Føhn reports what goes wrong in the commands you already run: `wp foehn inspect`, `wp foehn discovery:status` and the error a failed render throws. Each message says what is wrong and, when the cause is known, gives the fix on one line, after `Fix:`.

## Classes discovery skips

A class that carries an attribute but breaks the contract of that attribute is not registered. Discovery skips it, records why, and registers every other class. One broken class does not stop the site.

| Attribute                                                       | What makes discovery skip the class                                                                                                                   |
| --------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------- |
| `#[AsPostType]`                                                 | The class does not extend `Timber\Post`                                                                                                               |
| `#[AsTaxonomy]`                                                 | The class does not extend `Timber\Term`                                                                                                               |
| `#[AsTimberModel]`                                              | The class extends neither `Timber\Post` nor `Timber\Term`                                                                                             |
| `#[AsBlock]`, `#[AsContextProvider]`, `#[AsTemplateController]` | The class does not implement the interface of the attribute                                                                                           |
| `#[AsBlockBinding]`                                             | The class does not implement the interface, or the source name has no namespace                                                                       |
| `#[AsSettingsPage]`, `#[AsCustomizerSection]`                   | The class does not implement `SettingsInterface`                                                                                                      |
| `#[AsCliCommand]`, `#[AsSeeder]`                                | The class does not implement the interface of the attribute                                                                                           |
| `#[AsCliCommand]`                                               | The class is in a package that has no valid WP-CLI namespace. See [The namespace of a package](/guide/custom-cli-commands#the-namespace-of-a-package) |
| `#[AsJsonLd]`                                                   | The class does not implement `JsonLdProviderInterface`                                                                                                |
| `#[AsTwigExtension]`                                            | The class does not extend `Twig\Extension\AbstractExtension`                                                                                          |
| `#[AsCron]`                                                     | The class has no public `__invoke()` method, or the cron expression is not valid                                                                      |
| `#[AsCron]` with `monitor`                                      | The interval is shorter than 60 seconds, or the monitor slug is not valid. Only the Sentry monitor is dropped: the cron still runs                    |
| `#[AsJob]`                                                      | `__invoke()` is missing, or it does not take one parameter typed with a class                                                                         |
| `#[AsRewriteRule]`                                              | `after` is not `top` or `bottom`                                                                                                                      |
| `#[AsPostMeta]`                                                 | The type, the object type, the REST schema or the sanitizer is not valid (only that key is skipped)                                                   |
| `#[AsAcfBlock]`, `#[AsAcfFieldGroup]`                           | The class does not implement the interface of the attribute                                                                                           |
| `hooks` in `foehn.config.php`                                   | The class does not exist                                                                                                                              |

The records are discovery items, so the [discovery cache](/guide/discovery-cache) stores them with the rest: a request served from the cache knows what the scan skipped. When [`debug`](/api/foehn-config#debug) is on, each one is also raised as a PHP warning on every request.

## Reading the problems

`wp foehn inspect` starts its summary with them:

```
problems — 2: App\Models\Gallery #[AsPostType], App\Models\Article #[AsPostType]
post-types — 1: article
...

Problems with their fix: wp foehn inspect problems
```

`wp foehn inspect problems` prints each one in full, and `--format=json` gives `class`, `attribute`, `reason` and `fix` for each row:

```bash
wp foehn inspect problems --format=json
```

```json
{
  "problems": [
    {
      "class": "App\\Models\\Gallery",
      "attribute": "#[AsPostType]",
      "reason": "App\\Models\\Gallery has #[AsPostType] but does not extend Timber\\Post, so the post type is not registered.",
      "fix": "Declare App\\Models\\Gallery with `extends \\Timber\\Post`."
    }
  ]
}
```

`fix` is `null` when the cause is not known: a class named in `hooks` whose discovery threw gives the message of the exception only.

The `problems` section of `inspect` also lists the links between post types and taxonomies that point at nothing: a post type that names a taxonomy in `taxonomies`, or a taxonomy that names a post type in `postTypes`, when no Føhn attribute declares it and WordPress does not register it. WordPress ignores such a link without a word. Core types such as `category` and the types of plugins count as registered. These rows are computed when `inspect` runs, so they are not in `discovery:status`.

`wp foehn discovery:status` prints the classes discovery skipped, one line each:

```
Problems: 1
  App\Models\Gallery has #[AsPostType] but does not extend Timber\Post, so the post type is not registered. Fix: Declare App\Models\Gallery with `extends \Timber\Post`.
```

After a fix, run `wp foehn discovery:clear` when the discovery cache is on, so the next request scans the class again.

## Rendering errors

`TimberViewEngine` throws `Studiometa\Foehn\Views\ViewRenderingFailed`, a `RuntimeException`, when a view cannot be rendered. Its message names the view that was asked for, which is often not the template that failed.

A Twig error keeps the template and the line where Twig failed, and Twig's own message. The Twig error is the previous exception:

```
Rendering the view 'pages/single' failed in partials/card.twig at line 2: Unable to find template "partials/missing.twig" (looked into: /var/www/html/wp-content/themes/my-theme/templates).
```

A missing view names every view that was tried, the directories Timber searched, and the file to create:

```
No template found for the views 'pages/single-product', 'pages/single'. Searched pages/single-product.twig, pages/single.twig in: /var/www/html/wp-content/themes/my-theme, /var/www/html/wp-content/themes/my-theme/templates. Fix: create one of pages/single-product.twig, pages/single.twig in /var/www/html/wp-content/themes/my-theme/templates.
```

The directories are the ones Timber's loader searches, from `TimberConfig::$templatesDir` and the `timber/locations` filter. `exists()` asks the same loader, so a view `exists()` finds is a view `render()` finds.

## The error log

In the `local` and `development` environments, Føhn writes the errors of the site to a log, and `wp foehn errors` prints the last one. In the other environments, the `FOEHN_RECORD_ERRORS` environment variable turns it on, and a request signed with the `X-Foehn-Smoke` header always records its errors. An agent that changed code reads it after it loads a page, instead of a browser or the PHP log. For the JavaScript errors of the page, see [Browser Errors](/guide/browser-errors).

```bash
wp foehn errors
```

```
Studiometa\Foehn\Views\ViewRenderingFailed: Rendering the view 'pages/404' failed in pages/404.twig at line 18: Variable "price" does not exist.
  exception at 2026-11-12 11:25:42 UTC in vendor/studiometa/foehn/src/Views/ViewRenderingFailed.php:67
  twig pages/404.twig:18
  caused by Twig\Error\RuntimeError: Variable "price" does not exist in "pages/404.twig" at line 18.
  GET /no-such-page/ · template 404 · controller App\Controllers\Error404Controller · view pages/404.twig
  context site, theme, user, menus, post, posts, current_year
    theme/app/Controllers/Error404Controller.php:21 Studiometa\Foehn\Views\TimberViewEngine->render()
    +7 other frames
```

### What is recorded

- each uncaught exception;
- each exception that code gives to `Studiometa\Foehn\report()`, marked as handled. See [Error Reporting](/guide/error-reporting);
- each `Exception` that WP-CLI catches around a command, marked as handled;
- each exception of an `#[AsJob]` handler or an `#[AsCron]` class, marked as handled. Action Scheduler catches it and marks the action failed;
- each fatal error;
- each warning and notice raised in the theme's own code: a PHP file of the theme directory, or a Twig template of the theme. The `vendor` and `node_modules` directories of the theme are not its own code. A warning of WordPress, a plugin or a Composer package is not recorded.

A warning that `error_reporting()` leaves out is not recorded: a warning silenced with `@`, and a notice when `WP_DEBUG` is off, because WordPress then leaves notices out. Deprecations are not recorded: `wp foehn verify --profile=updates` reports them. One request writes each fingerprint once, and at most 20 entries. All requests together write one fingerprint at most 10 times per minute, so a warning in a partial of each page does not fill the log. A signed request is not limited.

Recording starts when the theme boots Føhn. An error raised before, in WordPress core or in a plugin that loads first, is not recorded. An exception that code catches is not recorded, unless the code gives it to `report()`. One other case is different: WP-CLI 3 catches each `Exception` that a command throws, the callbacks of `wp cron event run` included, and prints it as `Error: <class>: <message>` with exit status 1. Føhn puts its own logger in front of the WP-CLI logger, reads the exception from that call, and records it. An exception that a command catches and gives to `WP_CLI::error()` itself is not recorded. PHP does not see the `Exception` that WP-CLI catches, so the debug log has no entry for it.

### The fields of an entry

The fields that OpenTelemetry names have its names, so a log collector can send an entry as it is. See [Collect the Error Log](/guide/error-log-collection).

| Field                         | Content                                                                                                                                 |
| ----------------------------- | --------------------------------------------------------------------------------------------------------------------------------------- |
| `time`                        | UTC, ISO 8601                                                                                                                           |
| `level`                       | `exception`, `fatal`, `warning` or `notice`                                                                                             |
| `handled`                     | `true` for an exception that code caught and reported, `false` for the others                                                           |
| `source`                      | What caught and reported a handled exception: `report`, `wp-cli`, `job` or `cron`. `null` for the others                                |
| `exception.type`              | The exception class, or the PHP error type, such as `E_WARNING`                                                                         |
| `exception.message`           | The message, cut after 2000 characters                                                                                                  |
| `exception.stacktrace`        | The frames of the theme's own code in call order, one per line, then `+N other frames` for WordPress, plugins and packages              |
| `fingerprint`                 | 8 hexadecimal characters from the type, the file, the line and the message without its numbers. The same error has the same fingerprint |
| `file`, `line`                | Where it was thrown or raised, relative to the Composer project or to WordPress                                                         |
| `twig`                        | `template:line` in the Twig template, when the error comes from a view                                                                  |
| `previous`                    | The previous exceptions, as `Class: message`, up to 3                                                                                   |
| `method`, `url`               | The HTTP method and the request URI without the values of its query arguments, or `CLI` and the WP-CLI command                          |
| `template`                    | The WordPress template Føhn matched, such as `single-product`                                                                           |
| `controller`                  | The template controller that handles it, or `null`                                                                                      |
| `view`, `context`             | The last Twig view Timber rendered, and the keys of its context (up to 40)                                                              |
| `http.request.id`             | The id of the traced request, as its `X-Foehn-Trace` header gives it, or `null`. See [Request Trace](/guide/request-trace)              |
| `service.name`                | `OTEL_SERVICE_NAME`, or `service.name` in `OTEL_RESOURCE_ATTRIBUTES`, or the `name` of the project in its `composer.json`               |
| `service.version`             | `service.version` in `OTEL_RESOURCE_ATTRIBUTES`, or the version of the project as Composer gives it, such as `dev-main@1a2b3c4`         |
| `deployment.environment.name` | The environment, such as `production`                                                                                                   |
| `foehn.version`               | The installed version of `studiometa/foehn`                                                                                             |

An entry holds paths, messages and URLs. It holds no request body, no cookie and no value of a query argument: `/reset/?key=secret` is written `/reset/?key`.

An entry that an earlier version of Føhn wrote has `class`, `message`, `stack` and `requestId`. `wp foehn errors` still reads it.

### The command

| Option             | Effect                                                                                    |
| ------------------ | ----------------------------------------------------------------------------------------- |
| `--limit=<n>`      | Print the last `n` entries, the newest first. Defaults to 1                               |
| `--level=<levels>` | Only these levels, separated by commas: `exception,fatal`                                 |
| `--since=<date>`   | Only entries recorded at or after this date: `2026-11-12 10:00`, `-10 minutes`, `-1 hour` |
| `--request=<id>`   | Only the entries of one traced request: the id `wp foehn trace` prints                    |
| `--format=json`    | Every field of each entry, as a JSON array on one line                                    |
| `--clear`          | Delete the log                                                                            |

The text cuts a message after 300 characters and gives the first 5 lines of the stack. JSON gives the whole message and every frame.

### The log file

The log is `var/log/foehn/errors.jsonl` in the project, the directory above the web root. The web server cannot serve it. The `FOEHN_ERROR_LOG_DIR` environment variable gives another directory: give the same value to PHP-FPM and to WP-CLI. The PHP user must be able to write there; `wp foehn errors` shows a warning when it cannot. In the [runtime image](/guide/docker-image), the log is `/var/log/foehn/errors.jsonl`.

It has one JSON object per line. When the next entry would make it larger than 256 KB, it becomes `errors.1.jsonl` and the oldest file is deleted. The log never holds more than 3 files. `errors-rate.json` beside it holds the counts of the rate limit.

Add `/var/` to the `.gitignore` of the project. The starter does.

### When errors are recorded

In this order:

1. `ErrorsConfig::$recordErrors`, when the config sets it: `true` records, `false` does not.
2. The `FOEHN_RECORD_ERRORS` environment variable: `1`, `true`, `on` or `yes` records, `0`, `false`, `off` or `no` does not.
3. The environment (`WP_ENVIRONMENT_TYPE`): errors are recorded in `local` and `development`.

A request signed with the `X-Foehn-Smoke` header records its errors in any case. See [Signed requests](/guide/request-trace#signed-requests).

To record the errors of a production site, set the variable for PHP-FPM and WP-CLI, with no deploy:

```sh
FOEHN_RECORD_ERRORS=1
```

Or set the value in a config file of the environment:

```php
<?php
// app/errors.staging.config.php

use Studiometa\Foehn\Config\ErrorsConfig;

return new ErrorsConfig(recordErrors: true);
```

See [ErrorsConfig](/api/errors-config).

Each error costs one file write, and the rate limit one more. Føhn does not send the log anywhere: a log collector of the infrastructure does. See [Collect the Error Log](/guide/error-log-collection).

### How it hooks into PHP and WordPress

The recorder adds a PHP error handler, a PHP exception handler and a shutdown function, and it changes nothing in how PHP and WordPress handle the error:

- The error handler records the warning, then gives it to the handler that was there before, or to PHP.
- The exception handler records the exception, then gives it to the handler that was there before. With none, it throws the exception again, so PHP ends the request with its own fatal error.
- The shutdown function reads `error_get_last()`. WordPress's fatal error handler (`WP_Fatal_Error_Handler`) reads the same value in its own shutdown function, which runs first, and shows its error page as usual.

## The debug log

The error log holds the errors of the theme's own code. A warning of WordPress, a plugin or a package, an `error_log()` message and an error raised before the theme boots go to the debug log of WordPress. `wp foehn log` reads it as entries, and groups the entries that repeat.

```bash
wp foehn log
```

```
Undefined variable $price
  warning ×12 at 2026-11-12 10:42:13 UTC in theme/app/Controllers/ProductController.php:24, first at 2026-11-12 10:00:00 UTC

Uncaught RuntimeException: Boom
  fatal at 2026-11-12 10:00:05 UTC in theme/app/Foo.php:12
    #0 web/wp/wp-includes/class-wp-hook.php(324): App\Foo->run()
    #1 web/wp/wp-includes/plugin.php(517): WP_Hook->do_action()
    #2 theme/functions.php(8): do_action()
    +2 more lines
```

### Which file it reads

WordPress writes the log when `WP_DEBUG` and `WP_DEBUG_LOG` are on: `wp_debug_mode()` points PHP's `error_log` setting at `wp-content/debug.log`, or at the path `WP_DEBUG_LOG` holds. So the file holds PHP's warnings, notices, deprecations and fatal errors, and the `error_log()` messages of WordPress, plugins and the theme. The `wp-config.php` of a Føhn project sets `WP_DEBUG_LOG` to the value of `WP_DEBUG`: set `WP_DEBUG=true` in `.env` to turn the log on.

When `WP_DEBUG_LOG` is off, the command says how to turn it on and exits with an error. When `WP_DEBUG` is off and the file exists, it prints the entries and says that WordPress writes nothing new to the file. When the user that runs WP-CLI cannot read the file, it says so and exits with an error.

### Entries and groups

An entry starts with the date PHP writes, such as `[12-Nov-2026 10:00:00 UTC]`. The lines without a date that follow belong to it: the stack trace of an uncaught exception, or a message of several lines such as an `error_log(print_r($value, true))`. Xdebug writes each frame of its stack trace with a date of its own; these frames go to the trace of the entry above.

| Level        | Entries                                                             |
| ------------ | ------------------------------------------------------------------- |
| `fatal`      | `PHP Fatal error`, `PHP Parse error`, `PHP Recoverable fatal error` |
| `warning`    | `PHP Warning`                                                       |
| `notice`     | `PHP Notice`, such as `_doing_it_wrong()`                           |
| `deprecated` | `PHP Deprecated`                                                    |
| `log`        | A message without a PHP error type, such as an `error_log()` call   |

Entries with the same level, message, file and line are one group. The groups seen last come first.

| Field           | Content                                                                    |
| --------------- | -------------------------------------------------------------------------- |
| `level`         | One of the levels above                                                    |
| `message`       | The message, without the file and line PHP adds, cut after 2000 characters |
| `file`, `line`  | Where PHP raised it, relative to the Composer project or to WordPress      |
| `count`         | How many entries the group has                                             |
| `first`, `last` | When the first and the last entry were written, UTC, ISO 8601              |
| `trace`         | The stack trace of the last entry, up to 50 lines                          |

### The command

| Option             | Effect                                                                                   |
| ------------------ | ---------------------------------------------------------------------------------------- |
| `--limit=<n>`      | Print `n` groups. Defaults to 20                                                         |
| `--level=<levels>` | Only these levels, separated by commas: `fatal,warning`                                  |
| `--since=<date>`   | Only entries written at or after this date: `2026-11-12 10:00`, `-10 minutes`, `-1 hour` |
| `--grep=<text>`    | Only entries whose message, file or stack trace contains this text. Case does not matter |
| `--format=json`    | Every field of each group, as a JSON array on one line                                   |

The filters apply to the entries before they are grouped, so `count`, `first` and `last` count only the entries they keep. The text cuts a message after 300 characters and gives the first 3 lines of a trace.

A debug log can grow to gigabytes. The command reads only the last 8 MB of the file, and says so when it cuts it: in the text, or on standard error with `--format=json`. Nothing deletes or rotates the file: it belongs to WordPress.

## Related

- [Request Trace](/guide/request-trace)
- [CLI Commands](/guide/cli-diagnostics#project-inspection)
- [Discovery Cache](/guide/discovery-cache)
- [ViewEngineInterface](/api/view-engine-interface)
