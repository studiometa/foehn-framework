# Error Reporting

Føhn gives the exceptions that code catches to the error trackers of the project, such as Sentry or OpenTelemetry. A reporter is a class that implements `ExceptionReporter`. Code reports a caught exception with `Studiometa\Foehn\report()`.

Føhn does not start an error tracker. wp-sentry (or `\Sentry\init()` in `wp-config.php`) and the OpenTelemetry SDK own that. A reporter uses the SDK that is already started.

## Write a reporter

A class in `app/` that implements `Studiometa\Foehn\Contracts\ExceptionReporter` is a reporter. There is no attribute and no config key: discovery finds it.

```php
<?php

declare(strict_types=1);

namespace App\Reporters;

use Studiometa\Foehn\Contracts\ExceptionReporter;
use Throwable;

final class SentryReporter implements ExceptionReporter
{
    public function report(Throwable $e, array $context): void
    {
        \Sentry\withScope(static function (\Sentry\State\Scope $scope) use ($e, $context): void {
            $scope->setContext('foehn', $context);
            \Sentry\captureException($e);
        });
    }
}
```

Run `wp foehn discovery:clear` after you add or remove a reporter when the discovery cache is on.

- Discovery keeps each concrete class that implements the interface. An abstract class and an interface are not kept. A package can ship an abstract reporter, and a project turns it on with a class of one line, for example `final class Sentry extends SomeSentryReporter {}`.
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
| An uncaught exception, a fatal error, a PHP warning or a notice  | No        |          |
| An exception that code catches and does not give to `report()`   | No        |          |
| An exception that a command gives to `WP_CLI::error()` by itself | No        |          |

WP-CLI 3 catches each `Exception` that a command throws, the callbacks of `wp cron event run` included. PHP's exception handler does not see it, so an error tracker does not see it either. Under WP-CLI, Føhn puts its own logger in front of the WP-CLI logger when the error recorder runs or at least one reporter exists, and reports the exception from there. In production, where the recorder is off, a reporter still gets these exceptions.

## A reporter never breaks the request

Each reporter runs in a `try`, with its PHP warnings silenced. A reporter that throws or warns is skipped, and the next reporter runs. The request, the command or the job goes on.

## No double reporting

- Føhn never gives an uncaught exception, a fatal error or a PHP warning to the reporters. The error tracker gets them through its own handlers, which wp-sentry or `\Sentry\init()` installs before Føhn boots. The error recorder keeps those handlers in the chain.
- WP-CLI catches a command exception, so no global handler sees it. Føhn reports it once, from its WP-CLI logger.
- Each exception object reaches each reporter once per request, for example with `report($e)` and then a second `report($e)` in the code that called it. Do not call `report($e)` and then `throw $e`: the uncaught exception also goes to the handlers of the error tracker.
- Do not add a reporter that calls `do_action('sentry/captureException')` together with a reporter that calls the Sentry SDK: both would send the exception.
