# Jobs

Some work is too slow for the request that asks for it: resize an upload, import a file, call a slow API. The visitor or the editor must not wait for it. A job puts this work in a queue, and a later cron pass runs it in the background.

A job has two classes. The job holds the data, and the handler does the work:

```php
<?php

namespace App\Jobs;

use Studiometa\Foehn\Attributes\AsJob;

final readonly class ProcessImport
{
    public function __construct(
        public int $importId,
    ) {}
}

#[AsJob(group: 'imports')]
final class ProcessImportHandler
{
    public function __invoke(ProcessImport $job): void
    {
        // The work, in the background
    }
}
```

`dispatch()` puts the job in the queue:

```php
use function Studiometa\Foehn\dispatch;

dispatch(new ProcessImport(42));
```

[Action Scheduler](https://actionscheduler.org) stores the job as an action, and runs `ProcessImportHandler` on a next cron pass. The parameters of the attribute are in the [`#[AsJob]` reference](/api/as-job).

## Install Action Scheduler

Jobs and [crons](/guide/cron) use the same queue: Action Scheduler. The starter does not ship it. Install it from WordPress Packagist, then activate it:

```bash
composer require wpackagist-plugin/action-scheduler
wp plugin activate action-scheduler
```

Without Action Scheduler, `dispatch()` throws a `RuntimeException`. Action Scheduler runs its queue on WordPress cron passes, so a job runs only when a cron pass runs. In production, a real cron must run them: see [The real cron](/guide/verification#the-real-cron).

## The job and its handler

The job is an object that holds data only. The handler is a class with `#[AsJob]` and a public `__invoke()` method with exactly one parameter, typed with the class of the job. Discovery reads that type to know which handler runs which job. One job class has one handler.

The container builds the handler when the job runs, so the handler can ask for services in its constructor:

```php
#[AsJob]
final readonly class MeasurePlaceholderColorHandler
{
    public function __construct(
        private ImageTransformer $transformer,
    ) {}

    public function __invoke(MeasurePlaceholderColor $job): void
    {
        // ...
    }
}
```

A handler with no public `__invoke()`, or with a parameter that is not typed with a class, is not registered. `wp foehn inspect problems` says why. See [Classes discovery skips](/guide/troubleshooting#classes-discovery-skips).

## Dispatch a job

```php
use function Studiometa\Foehn\dispatch;

// On the next cron pass
dispatch(new ProcessImport(42));

// Not before 5 minutes from now
dispatch(new ProcessImport(42), delay: 300);
```

`delay` is a number of seconds. The job runs on the first cron pass after this time, not at this time.

`dispatch()` throws a `RuntimeException` when Action Scheduler is not active, or when no `#[AsJob]` class handles the class of the job. To dispatch from a class, inject [`JobDispatcher`](/api/job-dispatcher) instead of the function: a test can then give a fake dispatcher.

## The payload

Action Scheduler stores the job in the database, as JSON. `JobSerializer` writes the public properties of the job, and makes the job again from them when it runs:

- Each public property must be a scalar, `null`, or an array of these. An object, such as a post, a `DateTime` or a service, throws an `InvalidArgumentException` when you dispatch. Give an ID, not a post.
- The job is made again through its constructor: each parameter of the constructor gets the property with the same name. Use constructor property promotion, as in the examples.
- A parameter typed `int`, `float`, `bool` or `string` gets the value cast to that type.
- A property that the payload does not have takes the default value of its parameter. When the parameter has no default, the job fails.
- The payload keeps the class name of the job. Rename the class of a job only when no action of it is pending.

Keep the payload small. The handler reads the current data from the database when it runs, so the job does not hold an old copy of it.

## Hook names and groups

Each job class has an action hook. Action Scheduler fires the hook, and Føhn runs the handler on it.

| Parameter of `#[AsJob]` | Default                                                                                                 |
| ----------------------- | ------------------------------------------------------------------------------------------------------- |
| `hook`                  | Made from the class of the job: `App\Jobs\ProcessImport` gives `foehn/app/jobs/process_import`          |
| `group`                 | `'foehn'`. The group of the actions in **Tools → Scheduled Actions**, to filter the jobs of one feature |

Give a `hook` when another plugin must schedule the same action, or to keep the hook when you rename the class.

## Tools → Scheduled Actions

Action Scheduler adds **Tools → Scheduled Actions** to the admin. Each dispatched job is a row: its hook, its arguments (the payload), its group, its status (`Pending`, `In-progress`, `Complete`, `Failed`, `Canceled`) and its log. Filter by group to see the jobs of one feature. "Run" runs a pending action now.

On the command line, `wp action-scheduler run` runs the pending actions, and `wp action-scheduler action list --group=imports` lists the actions of a group.

## Failures

An exception of the handler marks the action `Failed`, and its message goes to the log of the action. Action Scheduler does not run a failed action again: there is no retry. To run the work again, dispatch the job again, or make the handler idempotent and dispatch the job from a cron.

Action Scheduler catches the exception, so no global error handler sees it. Føhn runs each handler in `JobRunner`, which gives the exception to the [reporters](/guide/error-reporting#job-and-cron-failures) with `source: job`, the class of the handler, the hook, the group and the ID of the action. When the error recorder runs, `wp foehn errors` shows it as `exception, handled (job)`.

A failure that the job can accept is not an exception. Give it to [`report()`](/api/helpers#report) and return: the action is then `Complete`, and the reporters still see the error.

## Traces

With the Sentry or the OpenTelemetry reporter, each run of a job is also a trace: a Sentry transaction with the op `queue.process`, or an OpenTelemetry `CONSUMER` span named `process {hook}`. The exception of a handler links to the trace of its run. See [Traces of jobs and crons](/guide/error-reporting#traces-of-jobs-and-crons). A reporter of your own traces runs when it implements [`TracesJobs`](/api/traces-jobs).

## Jobs and crons

A job runs one time, when the code dispatches it. A [cron](/guide/cron) runs again and again, on a schedule. Both are Action Scheduler actions: they share the queue, **Tools → Scheduled Actions**, the failure rules and the traces.

A cron that has a lot of work can dispatch one job for each item. Each item then fails alone, and a failure stops no other item.

## In the demo

The demo measures the average color of each photograph, for the placeholder of its lazy image. `Demo\Hooks\PlaceholderColorHooks` dispatches a `MeasurePlaceholderColor` job when an editor uploads an image, and `MeasurePlaceholderColorHandler` reads a small copy of the image on the next cron pass. The migration `MeasurePlaceholderColors` dispatches the same job for the images that existed before the hook. See [Migrations](/guide/migrations#the-demo).

## See Also

- [`#[AsJob]`](/api/as-job)
- [`dispatch()`](/api/helpers#dispatch)
- [`JobDispatcher`](/api/job-dispatcher)
- [Cron Jobs](/guide/cron)
- [Error Reporting](/guide/error-reporting#job-and-cron-failures)
