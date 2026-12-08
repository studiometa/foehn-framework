# ExceptionReporter

Sends an exception that code caught to an error tracker, such as Sentry or OpenTelemetry. There is no attribute: discovery keeps each concrete class that implements this interface, and the container makes each one. See [Error Reporting](/guide/error-reporting).

## Signature

```php
<?php

namespace Studiometa\Foehn\Contracts;

use Throwable;

interface ExceptionReporter
{
    /**
     * @param array<string, scalar|null> $context
     */
    public function report(Throwable $e, array $context): void;
}
```

## What a reporter gets

A reporter gets these exceptions:

- each exception that code gives to `Studiometa\Foehn\report()`;
- each `Exception` that WP-CLI catches around a command;
- each exception of an `#[AsJob]` handler or an `#[AsCron]` class.

It never gets an uncaught exception, a fatal error or a PHP warning. The error tracker gets those through its own handlers.

## The context

`$context` is flat: each value is a scalar or `null`.

| Key                                               | Value                                                                       |
| ------------------------------------------------- | --------------------------------------------------------------------------- |
| `source`                                          | What caught the exception: `report`, `wp-cli`, `job` or `cron`              |
| The keys of the exception                         | When the exception implements [`ProvidesContext`](./provides-context)       |
| The keys of the caller                            | The second argument of `report()`. On a key that both give, the caller wins |
| `job.class`, `job.hook`, `job.group`, `action_id` | For a job or a cron                                                         |

## Rules

- A reporter that throws an exception or raises a warning does not stop the request. The other reporters still run.
- An abstract class is not kept. A package can ship an abstract reporter, and a project turns it on with a concrete class of one line. The Sentry and OpenTelemetry reporters of Føhn work this way.
- A reporter that also implements [`TracesJobs`](./traces-jobs) traces each run of a job or a cron.

## Usage

```php
<?php

namespace App\Reporters;

use Psr\Log\LoggerInterface;
use Studiometa\Foehn\Contracts\ExceptionReporter;
use Throwable;

final readonly class LogReporter implements ExceptionReporter
{
    public function __construct(
        private LoggerInterface $logger,
    ) {}

    public function report(Throwable $e, array $context): void
    {
        $this->logger->error($e->getMessage(), ['exception' => $e, ...$context]);
    }
}
```

## Related

- [Guide: Error Reporting](/guide/error-reporting)
- [ProvidesContext](./provides-context)
- [TracesJobs](./traces-jobs)
- [Helpers: `report()`](./helpers)
