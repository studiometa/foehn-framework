# TracesJobs

Traces each run of an `#[AsJob]` handler or an `#[AsCron]` class in an error tracker: a transaction, a span or a cron check-in. The Sentry and OpenTelemetry reporters of Føhn implement it.

## Signature

```php
<?php

namespace Studiometa\Foehn\Contracts;

use Studiometa\Foehn\Jobs\JobRun;

interface TracesJobs
{
    /**
     * Call the work once, inside the trace of the run, and throw its exception again.
     *
     * @param callable(): void $work
     */
    public function trace(JobRun $run, callable $work): void;
}
```

## Behavior

Only a discovered [`ExceptionReporter`](./exception-reporter) is a tracer: the class must implement both interfaces. `JobRunner` runs the handler inside the trace of each reporter that implements `TracesJobs`. With no such reporter, a run is not traced.

The exception of the run reaches the reporters inside the trace, so an error event links to the transaction or the span of its run.

`trace()` must call `$work` one time, and throw its exception again. A tracer that fails never stops the run. See [A tracer never breaks a run](/guide/error-reporting#a-tracer-never-breaks-a-run).

## JobRun

| Property    | Type            | Description                                                                                             |
| ----------- | --------------- | ------------------------------------------------------------------------------------------------------- |
| `source`    | `'job'\|'cron'` | What runs                                                                                               |
| `className` | `string`        | The handler class or the cron class. When nothing is registered for the run: the job class, or the hook |
| `hook`      | `string`        | The hook that Action Scheduler fired                                                                    |
| `group`     | `?string`       | The Action Scheduler group, or `null` when nothing is registered for the run                            |
| `actionId`  | `?int`          | The id of the Action Scheduler action, or `null` outside an action                                      |
| `monitor`   | `?CronMonitor`  | The cron monitor that `#[AsCron(monitor: ...)]` asks for                                                |

## Related

- [Guide: Traces of jobs and crons](/guide/error-reporting#traces-of-jobs-and-crons)
- [Guide: Jobs](/guide/jobs)
- [ExceptionReporter](./exception-reporter)
