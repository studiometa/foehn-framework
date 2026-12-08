# Error Reporting

Føhn gives the exceptions that code catches to the error trackers of the project, such as Sentry or OpenTelemetry. A reporter is a class that implements `ExceptionReporter`. Code reports a caught exception with `Studiometa\Foehn\report()`.

Føhn does not start an error tracker. wp-sentry (or `\Sentry\init()` in `wp-config.php`) and the OpenTelemetry SDK own that. A reporter uses the SDK that is already started.

## Turn on Sentry or OpenTelemetry

Føhn ships two reporters: `Studiometa\Foehn\Integrations\Sentry\SentryReporter` and `Studiometa\Foehn\Integrations\OpenTelemetry\OpenTelemetryReporter`. They are abstract, so they do nothing until a project turns one on. Turn one on with a class of one line in `app/`:

```php
<?php

declare(strict_types=1);

namespace App\Reporters;

use Studiometa\Foehn\Integrations\Sentry\SentryReporter;

final class Sentry extends SentryReporter {}
```

```php
<?php

declare(strict_types=1);

namespace App\Reporters;

use Studiometa\Foehn\Integrations\OpenTelemetry\OpenTelemetryReporter;

final class OpenTelemetry extends OpenTelemetryReporter {}
```

The reporters use the SDK that is already started. They do not start it, do not read a DSN and have no options. `sentry/sentry` and `open-telemetry/api` are not dependencies of Føhn: install the one you use. Without it, the reporter does nothing, and gives a notice when `FoehnConfig::debug` is on.

They are abstract because Føhn scans its own package too: a concrete reporter in Føhn would turn on in every project. Discovery skips abstract classes.

### Sentry

`SentryReporter` sends each reported exception to the current Sentry hub, in a scope of its own:

- the context goes into a `foehn` context of the event;
- the tags are `foehn.source` and, for a job, `job.class`;
- the exception mechanism is handled for `report()`, and unhandled for an exception that WP-CLI, a job or a cron caught.

When the SDK has no client (no DSN, or the SDK did not start), it does nothing.

Start the SDK with one of these, not both:

- **wp-sentry.** Install the [wp-sentry-integration](https://github.com/stayallive/wp-sentry) plugin and set `WP_SENTRY_PHP_DSN` (and `WP_SENTRY_ENV`) in `config/wordpress.config.php` or `config/wordpress.<environment>.config.php`. The plugin starts the SDK before the theme loads, and installs the Sentry handlers for uncaught exceptions and fatal errors.
- **`\Sentry\init()`.** Require `sentry/sentry` and call it in `config/wordpress.<environment>.config.php`:

  ```php
  // config/wordpress.production.config.php
  \Sentry\init([
      'dsn' => 'https://<key>@<organization>.ingest.sentry.io/<project>',
      'environment' => 'production',
  ]);
  ```

### OpenTelemetry

`OpenTelemetryReporter` does two things for each reported exception:

- it records the exception on the current span (`Span::getCurrent()->recordException()`), with each key of the context as an attribute `foehn.<key>`. For an exception that WP-CLI, a job or a cron caught, it also sets the status of the span to error;
- it emits one log record through `Globals::loggerProvider()`, with the severity `ERROR`, the `exception.type`, `exception.message` and `exception.stacktrace` attributes, the `foehn.*` attributes and the current span.

Install `open-telemetry/sdk` and an exporter, for example `open-telemetry/exporter-otlp`, and start the SDK with its autoloader: set `OTEL_PHP_AUTOLOAD_ENABLED=true`, `OTEL_SERVICE_NAME`, `OTEL_EXPORTER_OTLP_ENDPOINT` and `OTEL_LOGS_EXPORTER=otlp` in the environment of PHP. Set them for WP-CLI too, not only for PHP-FPM: the real cron and `wp foehn verify` run in the CLI. With the runtime image, set them in the environment of the container: PHP-FPM and the CLI both get it. `open-telemetry/opentelemetry-auto-wordpress` (with the `opentelemetry` PHP extension) creates the spans of the request. Without the SDK, the API has no span and no logger, and the reporter does nothing.

### Sentry with OpenTelemetry

Sentry's `OTLPIntegration` sends the OpenTelemetry spans to Sentry, and links each Sentry error to the current OpenTelemetry trace. To use both, turn on `SentryReporter` for the errors, and add `new \Sentry\Integration\OTLPIntegration()` to the `integrations` of `\Sentry\init()`. It needs Sentry tracing off (no `traces_sample_rate`).

### One reporter for each backend

Do not turn on two reporters that send to the same backend: each one sends the exception. For example, do not add `OpenTelemetryReporter` when your OpenTelemetry logs go to Sentry too, and do not add a reporter that calls `do_action('sentry/captureException')` together with `SentryReporter`.

### Check the backend before a deploy

`wp foehn verify --profile=production` has an `error-reporting` check. It fails when a Sentry reporter has no Sentry client with a DSN, or an OpenTelemetry reporter has no SDK. It warns when the site has no reporter and no Sentry client. See [Verification](./verification#error-reporting).

## Write a reporter

A class in `app/` that implements `Studiometa\Foehn\Contracts\ExceptionReporter` is a reporter. There is no attribute and no config key: discovery finds it.

```php
<?php

declare(strict_types=1);

namespace App\Reporters;

use Studiometa\Foehn\Contracts\ExceptionReporter;
use Throwable;

final class LogReporter implements ExceptionReporter
{
    public function report(Throwable $e, array $context): void
    {
        error_log(sprintf('Reported %s: %s %s', $e::class, $e->getMessage(), json_encode($context)));
    }
}
```

Run `wp foehn discovery:clear` after you add or remove a reporter when the discovery cache is on.

- Discovery keeps each concrete class that implements the interface. An abstract class and an interface are not kept. A package can ship an abstract reporter, and a project turns it on with a class of one line, as with the Sentry and OpenTelemetry reporters above.
- The container builds the reporter, so its constructor can ask for services. A reporter that the container cannot build is left out.
- The reporters run in order of class name.

## Report a caught exception

```php
use RuntimeException;

use function Studiometa\Foehn\report;

try {
    $rates = $this->client->fetchRates();
} catch (RuntimeException $e) {
    report($e, ['currency' => 'EUR']);
    $rates = [];
}
```

`report(Throwable $e, array $context = [])` gives the exception to each reporter. It never throws. The context is a flat array of scalars. `report()` adds `source: report`.

When the [error recorder](/guide/troubleshooting#the-error-log) runs, it records the exception too. `wp foehn errors` shows it as `exception, handled (report)`, and the entry has `handled: true` and `source: report`.

With no reporter and the recorder off, `report()` does nothing. It does not write to `error_log()`: the error log covers development, and production must have a reporter.

## The context of an exception

An exception that implements `Studiometa\Foehn\Contracts\ProvidesContext` gives its own context:

```php
use RuntimeException;
use Studiometa\Foehn\Contracts\ProvidesContext;

final class PaymentFailed extends RuntimeException implements ProvidesContext
{
    public function __construct(
        private readonly int $orderId,
        string $message,
    ) {
        parent::__construct($message);
    }

    public function context(): array
    {
        return ['order' => $this->orderId];
    }
}
```

Each reporter gets the context of the exception merged with the context of the caller. On a key that both have, the context of the caller wins.

## What reaches the reporters

| Exception                                                        | Reporters | `source` |
| ---------------------------------------------------------------- | --------- | -------- |
| Given to `report()`                                              | Yes       | `report` |
| An `Exception` that WP-CLI catches around a command              | Yes       | `wp-cli` |
| An exception of an `#[AsJob]` handler                            | Yes       | `job`    |
| An exception of an `#[AsCron]` class                             | Yes       | `cron`   |
| An exception in a section that a section request renders         | Yes       | `report` |
| An uncaught exception, a fatal error, a PHP warning or a notice  | No        |          |
| An exception that code catches and does not give to `report()`   | No        |          |
| An exception that a command gives to `WP_CLI::error()` by itself | No        |          |

WP-CLI 3 catches each `Exception` that a command throws, the callbacks of `wp cron event run` included. PHP's exception handler does not see it, so an error tracker does not see it either. Under WP-CLI, Føhn puts its own logger in front of the WP-CLI logger when the error recorder runs or at least one reporter exists, and reports the exception from there. In production, where the recorder is off, a reporter still gets these exceptions.

## Job and cron failures

Action Scheduler catches each exception of an action, wraps it in a new `Exception`, marks the action failed and keeps the message in its log. No global handler sees the exception. So Føhn runs each `#[AsJob]` handler and each `#[AsCron]` class in `Studiometa\Foehn\Jobs\JobRunner`, which gives the exception to the reporters and then throws it again. Action Scheduler still marks the action failed.

- The reporters get the original exception, with its class and its stack, not the wrapper of Action Scheduler.
- The context has `source` (`job` or `cron`), `job.class` (the handler or the cron class), `job.hook`, `job.group` and `action_id` (the ID of the Action Scheduler action, or `null` when the hook runs outside Action Scheduler).
- There is no attempt number: Action Scheduler does not retry a failed action.
- When the error recorder runs, `wp foehn errors` shows the exception as `exception, handled (job)` or `exception, handled (cron)`.

`JobRunner::runJob()` and `JobRunner::runCron()` are the callbacks of the hooks, so an OpenTelemetry hook on these methods watches each run with no code in the project.

## Traces of jobs and crons

The Sentry and OpenTelemetry reporters also trace each run of a job or a cron. They implement `Studiometa\Foehn\Contracts\TracesJobs`, and `JobRunner` runs the handler inside the trace of each discovered reporter that implements it. The exception is reported inside the trace, so the error links to the run. Without the reporter, or without the SDK, nothing is traced.

### Sentry

Each run is a transaction:

| Field  | Value                                                                                                                              |
| ------ | ---------------------------------------------------------------------------------------------------------------------------------- |
| Op     | `queue.process` for a job, `cron.run` for a cron                                                                                   |
| Name   | The handler class or the cron class                                                                                                |
| Status | `ok`, or `internal_error` when the run throws                                                                                      |
| Data   | `messaging.system: action_scheduler`, `messaging.destination.name` (the group), `messaging.message.id` (the action ID), `job.hook` |
| Tags   | `foehn.source` (`job` or `cron`) and `job.class`                                                                                   |

When a transaction already runs, for example the transaction of a WP-CLI command, the run is a child span of it, with the same op and data, and the class as its description. Sentry sends the transactions that `traces_sample_rate` (or `traces_sampler`) keeps.

A cron with `#[AsCron(monitor: ...)]` also sends cron check-ins: `in_progress`, then `ok` or `error`. See [Sentry Cron Monitors](/guide/cron#sentry-cron-monitors).

### OpenTelemetry

Each run is a `CONSUMER` span named `process {hook}`, the child of the current span, with these attributes:

| Attribute                    | Value                                      |
| ---------------------------- | ------------------------------------------ |
| `messaging.system`           | `action_scheduler`                         |
| `messaging.operation.type`   | `process`                                  |
| `messaging.destination.name` | The Action Scheduler group                 |
| `messaging.message.id`       | The ID of the Action Scheduler action      |
| `foehn.source`               | `job` or `cron`                            |
| `foehn.job.class`            | The handler class or the cron class        |
| `foehn.job.hook`             | The hook                                   |
| `error.type`                 | The class of the exception, when it throws |

The span is the current span while the handler runs: the reporter records the exception on it, and sets its status to error.

### A tracer never breaks a run

A tracer that throws before it runs the handler, or that does not run it, gets the handler run with no trace. A tracer that throws after the handler does not change the result. The handler runs once, and Action Scheduler gets its exception.

## A reporter never breaks the request

Each reporter runs in a `try`, with its PHP warnings silenced. A reporter that throws or warns is skipped, and the next reporter runs. The request, the command or the job goes on.

## No double reporting

- Føhn never gives an uncaught exception, a fatal error or a PHP warning to the reporters. The error tracker gets them through its own handlers, which wp-sentry or `\Sentry\init()` installs before Føhn boots. The error recorder keeps those handlers in the chain.
- WP-CLI catches a command exception, so no global handler sees it. Føhn reports it once, from its WP-CLI logger.
- Action Scheduler catches a job or cron exception, so no global handler sees it. Føhn reports it once, from `JobRunner`. A job that WP-CLI then sees, for example with `wp eval 'do_action(...)'`, is not reported again.
- Each exception object reaches each reporter once per request, for example with `report($e)` and then a second `report($e)` in the code that called it. Do not call `report($e)` and then `throw $e`: the uncaught exception also goes to the handlers of the error tracker.
- An `error` check-in of a Sentry cron monitor is not an error event. The exception of the cron reaches Sentry once, through the reporter.
- Do not turn on two reporters for one backend. See [One reporter for each backend](#one-reporter-for-each-backend).
- Do not add a reporter that calls `do_action('sentry/captureException')` together with a reporter that calls the Sentry SDK: both would send the exception.

## Logger

Føhn writes its own messages to a PSR-3 logger (`Psr\Log\LoggerInterface`) from its container. By default, `ErrorLogLogger` writes `[foehn] {message}` to `error_log()`, which `wp foehn log` reads. The level and the context do not change that line.

| Message                                                     | Level     | When                                                          |
| ----------------------------------------------------------- | --------- | ------------------------------------------------------------- |
| `section '<name>' is declared more than once; skipping ...` | `warning` | A page declares a section twice                               |
| `section rendering: <message>`                              | `error`   | A section request fails. The exception goes to `report()` too |
| `image <status> : <reason>`                                 | `warning` | The image route refuses a transform, with `WP_DEBUG` on       |

The page cache drop-in does not use the logger. It runs before WordPress, the theme and the Føhn container load, so it writes `Foehn page cache: <message>` to `error_log()` itself, with `WP_DEBUG` on.

### Give your own logger

Name a class that implements `LoggerInterface` in `app/logger.config.php`. The container makes it, so its constructor can ask for services. Føhn and your own code get the same logger from the container.

```php
<?php
// app/logger.config.php

use App\Logging\AppLogger;
use Studiometa\Foehn\Config\LoggerConfig;

return new LoggerConfig(logger: AppLogger::class);
```

A Monolog logger with the OpenTelemetry handler (`open-telemetry/opentelemetry-logger-monolog`):

```php
<?php

declare(strict_types=1);

namespace App\Logging;

use Monolog\Level;
use Monolog\Logger;
use OpenTelemetry\API\Globals;
use OpenTelemetry\Contrib\Logs\Monolog\Handler;

final class AppLogger extends Logger
{
    public function __construct()
    {
        parent::__construct('foehn', [new Handler(Globals::loggerProvider(), Level::Info)]);
    }
}
```

The Monolog handlers of Sentry (`Sentry\Monolog\Handler`) work the same way. A logger that wraps `\Sentry\logger()`, for the Sentry logs of wp-sentry (`WP_SENTRY_ENABLE_LOGS`):

```php
<?php

declare(strict_types=1);

namespace App\Logging;

use Psr\Log\AbstractLogger;
use Stringable;

final class SentryLogger extends AbstractLogger
{
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $logger = \Sentry\logger();
        // The message of Sentry is a sprintf() template: give it as a value.
        $arguments = ['%s', [(string) $message], array_filter($context, is_scalar(...))];

        match ($level) {
            'emergency', 'alert', 'critical' => $logger->fatal(...$arguments),
            'error' => $logger->error(...$arguments),
            'warning' => $logger->warn(...$arguments),
            'notice', 'info' => $logger->info(...$arguments),
            default => $logger->debug(...$arguments),
        };
    }
}
```

Do not send `error` messages of the logger to Sentry as events together with a Sentry reporter: a section that fails to render goes to `report()` and to the logger, so the exception would reach Sentry twice. Send the logger to Sentry logs, or start the Monolog handler at a level above `error`.

### Plugins that bundle psr/log

A WordPress plugin installed as a zip can bundle its own copy of `psr/log` without a prefix: Complianz and PW WooCommerce Gift Cards bundle v1, for example. When its autoloader loads `Psr\Log\LoggerInterface` first, that version is the one Føhn gets. `ErrorLogLogger` declares its methods with no type on `$level` and `$message`, so it works with `psr/log` v1, v2 and v3. Your own logger must be compatible with that version too: a class that extends Monolog 3 or `AbstractLogger` of v3 breaks with v1.

Plugins installed with Composer share the `vendor/` of the project, so Composer resolves one `psr/log` for them. To find a bundled copy:

```bash
find web/wp-content/plugins -path '*/vendor/psr/log' -type d
```

A copy whose namespace is prefixed (for example `Vendor_Prefix\Psr\Log`) does not matter.

## Related

- [ExceptionReporter](/api/exception-reporter)
- [ProvidesContext](/api/provides-context)
- [TracesJobs](/api/traces-jobs)
- [LoggerConfig](/api/logger-config)
- [ErrorsConfig](/api/errors-config)
- [Problems and Errors](/guide/troubleshooting)
- [Browser Errors](/guide/browser-errors)
- [Jobs](/guide/jobs)
