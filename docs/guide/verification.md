# Verification

`wp foehn verify` runs one named release gate against the booted site, writes a deterministic JSON report, and exits with a status your CI job or deployment script can act on.

```bash
wp foehn verify --profile=updates --output=build/foehn-verification.json
```

There are two profiles, for two different gates:

| Profile      | Run by                | Asks                                                                            |
| ------------ | --------------------- | ------------------------------------------------------------------------------- |
| `updates`    | CI                    | Did booting this site raise a PHP or WordPress diagnostic somebody must act on? |
| `production` | The deployment script | Is this booted site configured as a safe production installation?               |

The profile is required. There is no default, because a release gate that quietly ran the wrong subset is the failure this option exists to prevent.

## Options

| Option                 | Rule                                                                                                                                                                    |
| ---------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `--profile=<name>`     | Required, `updates` or `production`. A missing or unknown name exits `2`.                                                                                               |
| `--output=<path>`      | Required for `updates`, optional for `production`. Relative paths resolve from the working directory. Written atomically, on a pass and a failure alike.                |
| `--format=table\|json` | Terminal output only. Default `table`. `--format=json` prints the same bytes the report file holds, so a line copied out of a log matches a later grep of the artifact. |

There is no flag to select or skip individual checks. The profile owns what it runs.

## Exit status

| Status | Meaning                                                                                         |
| ------ | ----------------------------------------------------------------------------------------------- |
| `0`    | The profile passed.                                                                             |
| `1`    | Actionable diagnostics, or a failed check. The site has something to look at.                   |
| `2`    | Invalid arguments, a report that could not be written, or verification that reached no verdict. |

`1` and `2` are deliberately different: `1` means "your update broke something", `2` means "this gate did not run". A CI job that treats them the same cannot tell a real regression from a misconfigured step.

## What the `updates` profile observes

From the moment your theme calls `Kernel::boot()`, Føhn records four sources for the rest of the process:

- PHP errors, through `set_error_handler()`;
- `deprecated_function_run`;
- `deprecated_hook_run`;
- `doing_it_wrong_run`.

That covers Føhn's own initialization, discovery, every WordPress lifecycle hook the command reaches, and the command itself.

Collection never changes behaviour. The error handler records and then calls whatever handler was installed before it, passing that handler's verdict through; with no previous handler it returns `false` so PHP's normal handling runs. Nothing is suppressed, converted or raised twice.

Findings are deduplicated by type, symbol, message, file and line, and carry a `count`. Diagnostics raised inside WP-CLI stay in the report under `ignored` and do not affect the exit status: WP-CLI's own code raises deprecations on new PHP versions and no project can act on them. WP-CLI is recognised as a Phar (`phar://`) or, when it is a Composer dependency of the project, by the folder of the `wp-cli/*` packages (`vendor/wp-cli/`). That is the only ignore rule that ships, and there is no project allowlist.

## What it cannot observe

Read this list before you treat a clean report as a compatibility claim. The profile watches **one WP-CLI process**, and it cannot record:

- anything raised before your theme starts Føhn — WordPress core loading, mu-plugins and plugins all run first;
- diagnostics from any other process: an HTTP, REST, cron, queue or block-editor request raises its own, and this command never sees them;
- a fatal error that stops the theme or the command from loading, which ends the process before there is a report to write.

So a passing run means "this WP-CLI process raised nothing actionable", not "the update is safe". Two things stay your CI job's responsibility:

- **A boot failure or a missing command is an infrastructure failure of its own.** WordPress that cannot boot fails before `wp foehn verify` exists, so a non-zero status from a step that never printed a report is not a clean gate — classify it yourself.
- **Collect PHP-FPM and WordPress logs anyway.** They are where the diagnostics from every other process end up, and they remain part of reviewing an update.

`wp foehn verify` does not replace Pest, the smoke suite, HTTP checks, or browser tests.

## The report

```json
{
  "schema": 2,
  "profile": "updates",
  "status": "fail",
  "summary": {
    "passed": 0,
    "warned": 0,
    "failed": 1,
    "ignored": 0
  },
  "checks": [
    {
      "name": "runtime-diagnostics",
      "status": "fail",
      "summary": "1 actionable diagnostic in this process.",
      "details": {
        "diagnostics": [
          {
            "type": "deprecated_function",
            "symbol": "old_function",
            "message": "Use new_function() instead.",
            "version": "7.0.0",
            "file": "wp-content/plugins/example/plugin.php",
            "line": 42,
            "count": 1
          }
        ],
        "ignored": []
      }
    }
  ]
}
```

`schema` is `2`; bump-aware consumers should refuse a version they do not know. A check has one of four statuses: `pass`, `warn`, `fail` or `ignored`. The report `status` is `fail` when any check failed, and `pass` otherwise: a `warn` or an `ignored` check never fails a report. A `warn` is a finding to act on that does not make the site unsafe. The table output prints its details, as for a failure.

The report is deterministic, and that is a requirement rather than a nicety: two runs of an unchanged site produce the same bytes, so a diff between two CI artifacts is a change in the site.

- Checks are sorted by name, and diagnostics are sorted over the fields their identity is built from.
- Key order comes from the report, not from the order a check happened to fill it.
- **No timestamps, absolute paths, stack traces, environment URLs, keys or salts.** Paths are relative to the install — `wp-content/plugins/example/plugin.php` — and a Phar is named without being located: `phar://wp/php/WP_CLI/Runner.php`. A file that can be placed nowhere is reported by name alone.

The hook-based sources carry no file or line of their own, so Føhn derives them from the backtrace: the first frame that is neither WordPress core nor the collector. That is the code you have to change, rather than the core function that reported it.

## What the `production` profile checks

```bash
wp foehn verify --profile=production
```

Thirteen checks, and the profile exists only because all thirteen do — a gate shipped with some of its checks missing would report a pass that means less than the name on it.

| Check                | Passes when                                                                                                                                                                                                        |
| -------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `environment`        | Resolved `WP_ENVIRONMENT_TYPE` is exactly `production`.                                                                                                                                                            |
| `debug`              | `WP_DEBUG` and `WP_DEBUG_DISPLAY` are both off.                                                                                                                                                                    |
| `error-reporting`    | Each discovered Sentry reporter has a Sentry client with a DSN, and each OpenTelemetry reporter has the SDK. It warns when the site has no reporter and no Sentry client. See [Error reporting](#error-reporting). |
| `indexing`           | WordPress indexing is enabled (`blog_public`) and Føhn's [non-production guard](./security#non-production-indexing) is inactive.                                                                                   |
| `salts`              | All eight keys and salts exist, are unique, are long enough, and are not generated placeholders.                                                                                                                   |
| `real-cron`          | `DISABLE_WP_CRON` is on, so scheduled events do not depend on uncached traffic.                                                                                                                                    |
| `cron-heartbeat`     | [`foehn_cron_last_run`](#the-real-cron) is a timestamp inside the window this cadence allows.                                                                                                                      |
| `cron-backlog`       | No scheduled event is overdue past that same window.                                                                                                                                                               |
| `page-cache-storage` | If caching is on for production, its root resolves inside itself and is writable. In bucket storage, `S3_UPLOADS_BUCKET` is defined.                                                                               |
| `page-cache-snippet` | Each nginx page cache snippet in `config/nginx/` or `.ddev/nginx/` carries the policy of the current config and release. See [Installing the fast path](./page-cache#installing-the-fast-path).                    |
| `public-files`       | Each file of the [public directory](./public-files) is in the web root, with the same content.                                                                                                                     |
| `migrations-pending` | Every [migration](./migrations) of the project has run on the site: `wp foehn migrate --force` ran in the release step. A project with no migration passes.                                                        |
| `twig-cache`         | If the [Twig cache](/api/timber-config#twig-cache) is on, Twig can write its directory. Twig stops the render of a page when it cannot write a compiled template.                                                  |

**It does not adapt to the environment it finds.** Run against staging, it fails at the first check, on purpose: a gate that relaxed its rules when the site said `staging` would wave through a production machine whose `WP_ENVIRONMENT_TYPE` was simply wrong — and that is the misconfiguration most worth catching, because the page cache and the indexing guard key off the same value.

`--output` is optional here. A deployment script wants a verdict, and its verdict is the exit status.

### The real cron

Føhn assumes a real cron runs WordPress's scheduled events. The pseudo-cron fires on page loads, and a page cache answers most of them without PHP, so on a quiet site behind a warm cache it stops.

The generated `wp-config.php` reads `DISABLE_WP_CRON` from the environment, and it defaults to `true`. The host must then run this command on a schedule, as the site's application user:

```bash
wp cron event run --due-now
```

| Host           | How                                                                                           |
| -------------- | --------------------------------------------------------------------------------------------- |
| Runtime image  | Built in. See [Scheduled events](./docker-image#scheduled-events).                            |
| Laravel Forge  | A scheduled job, every minute: `wp cron event run --due-now --path=/home/forge/<site>/web/wp` |
| System crontab | `* * * * * cd /path/to/project && wp cron event run --due-now --quiet`                        |
| ddev, locally  | `ddev exec wp cron event run --due-now` when you need it, or a `web_extra_daemons` loop       |

Føhn schedules its own `foehn_cron_heartbeat` event every minute, on a `foehn_every_minute` recurrence. Each pass of the real cron finds it due and runs it, and it writes the current time to the `foehn_cron_last_run` option, not autoloaded. That option is the heartbeat `cron-heartbeat` reads, and the admin dashboard shows as **Last real run**. Nothing else writes it: a host without a real cron has no heartbeat.

`DISABLE_WP_CRON=false` gives the pseudo-cron back, for a site that cannot have a real cron. Production verification then fails `real-cron`.

### The cron window

`cron-heartbeat` and `cron-backlog` are judged against one number: twice the configured cadence plus five minutes. `FOEHN_CRON_SCHEDULE` sets the cadence and defaults to `15min`, so the default window is 35 minutes.

A host that runs its cron every minute, as above, can keep that default: the window is a maximum, not an expected age. Two intervals rather than one, because a cron fires on a fixed period and a pass takes as long as its events take — a deploy landing between two ticks can legitimately see one interval of silence. One number for both checks, because if the runner has been passing on schedule then nothing can be overdue by longer than the window in which it should have run: a stale heartbeat and a backlog are two symptoms of one fault.

**Scale-to-zero deployments must arrange an external scheduler.** A stopped machine runs no event and records no heartbeat, so this check fails — correctly, because its scheduled events genuinely are not running. See [the scheduler contract](./docker-image#scale-to-zero-and-the-scheduler-you-then-owe-the-site).

### Error reporting

A [reporter](./error-reporting) whose backend is not configured sends nothing, and nothing says so: the Sentry and OpenTelemetry reporters do nothing when their SDK did not start. The `error-reporting` check finds that.

| Result | When                                                                                                                                                                                                                               |
| ------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `fail` | A discovered reporter extends `SentryReporter`, and the current Sentry hub has no client with a DSN. Or a discovered reporter extends `OpenTelemetryReporter`, and the tracer provider of OpenTelemetry is the no-op one (no SDK). |
| `warn` | The site has no error reporting at all: no reporter, and no Sentry client that wp-sentry or `\Sentry\init()` started. A warning does not fail the profile. A new project sees it until it adds a reporter.                         |
| `pass` | Each Sentry or OpenTelemetry reporter has its backend. Another reporter passes: the check cannot know where it sends.                                                                                                              |

The details give the discovered reporter classes, `sentry_client` and `opentelemetry_sdk`.

The check runs under WP-CLI, so it sees the SDK as the CLI starts it. wp-sentry starts in the CLI too. The OpenTelemetry SDK autoloader reads the `OTEL_*` variables from the environment of the process: set them for the CLI too, not only for PHP-FPM. With the [runtime image](./docker-image), set them in the environment of the container: PHP-FPM and the CLI both get it. On a host where PHP-FPM gets them from its pool configuration, export them in the deploy script too.

### What it cannot prove

- **That no CDN or web server adds an `X-Robots-Tag`.** `indexing` reads WordPress and Føhn. A deployment that needs the end-to-end guarantee has to inspect the public HTTP response.
- **That every scheduled callback succeeded.** The heartbeat says a real cron ran the heartbeat event. A job that throws on every run can leave a fresh heartbeat behind it; Action Scheduler monitoring is a separate concern.
- **That the keys are secret.** `salts` checks that they exist, differ and are not placeholders. It cannot know whether one was committed to a repository.
- **That an exception reaches the backend.** `error-reporting` checks that the SDK has a DSN or a tracer provider. It sends nothing, so it cannot know whether the DSN is valid or the network reaches the collector.

### Secrets

The report never contains a key or salt — not a value, not a fragment, not even a length, because a length is a hint about a secret and the report is a file CI keeps. What it names is which of the eight constants had a problem, and those names are public.

For the same reason it carries no filesystem paths and no timestamps. The heartbeat is reported as a freshness state (`fresh`, `stale`, `missing`, `invalid`) and the window it was judged against, so two runs of an unchanged site produce the same bytes and a diff between two artifacts is a change in the site.

## In a deployment script

```bash
composer install --no-dev --optimize-autoloader

# The keys, the migrations, the caches, then the release gate: refuse to finish
# the deploy on unsafe production configuration.
vendor/bin/wp foehn deploy --warm

vendor/bin/wp foehn cache:config --server=nginx --write
```

This is the order of the [deploy script of the demo](https://github.com/studiometa/foehn-framework/blob/main/packages/demo/config/forge/deploy.sh). [`wp foehn deploy`](/guide/cli-deploy#the-deploy-command) runs `salts:generate --yes`, `wp core update-db`, `migrate --force`, `discovery:clear`, `cache:clear`, `cache:warm --sync` and `verify --profile=production`, in this order. `salts:generate --yes` writes only the security keys that are missing. `migrate --force` runs before `verify`, because the production profile fails on a pending migration. See [Deploy Commands](/guide/cli-deploy).

Exit `1` means a check failed and the deploy should stop. Exit `2` means the gate could not run at all, which is not a passing site either. A WordPress that cannot boot fails before the command exists, so the script must treat a missing command as its own infrastructure failure.

## In CI, after a WordPress update

```yaml
name: WordPress updates

on:
  schedule:
    - cron: "0 6 * * 1"
  workflow_dispatch:

jobs:
  updates:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v4

      - name: Update WordPress core and plugins
        run: composer update johnpbloch/wordpress "wpackagist-plugin/*"

      - name: Boot the site
        run: ./bin/ci-install.sh

      # A step of its own, so a boot failure is not read as a clean gate. The command
      # cannot report on a WordPress that never started.
      - name: Verify the command exists
        run: wp foehn verify --help > /dev/null

      - name: Verify the update
        run: |
          mkdir -p build
          wp foehn verify --profile=updates --output=build/foehn-verification.json

      # `always()`, because the report on a failing run is the one worth keeping.
      - name: Keep the report
        if: always()
        uses: actions/upload-artifact@v4
        with:
          name: foehn-verification
          path: build/foehn-verification.json

      # Everything the command could not see: another process's diagnostics.
      - name: Keep the logs
        if: always()
        run: cat web/wp-content/debug.log php-fpm.log || true
```

Keep the passing reports too. The artifact from the last good run is what makes the first failing one readable: `git diff` between the two says exactly which finding is new.

## See also

- [CLI Commands](/guide/cli-commands) — the other built-in commands
- [Deploy Commands](/guide/cli-deploy) — the commands of a deploy
- [Discovery Cache](/guide/discovery-cache) — the cold and warm states a verification run covers
