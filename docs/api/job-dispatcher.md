# JobDispatcher

Queues a job object for its `#[AsJob]` handler. The `dispatch()` helper calls it. Inject it when a class must check that the queue is available first.

## Signature

```php
<?php

namespace Studiometa\Foehn\Contracts;

interface JobDispatcher
{
    public function dispatch(object $job, ?int $delay = null): void;

    public function isAvailable(): bool;
}
```

## Methods

| Method          | Description                                                                                                       |
| --------------- | ----------------------------------------------------------------------------------------------------------------- |
| `dispatch()`    | Queue the job. `$delay` is the number of seconds before it runs. `null` (the default) runs it as soon as possible |
| `isAvailable()` | Whether the queue can take jobs: `as_schedule_single_action()` exists                                             |

## Implementation

The kernel binds `ActionSchedulerJobDispatcher`. It serializes the job, and schedules one Action Scheduler action on the hook and the group of the handler. It throws a `RuntimeException` when:

- Action Scheduler is not available;
- no `#[AsJob]` handler takes the class of the job.

## Usage

```php
<?php

use App\Jobs\SendNewsletter;
use Studiometa\Foehn\Contracts\JobDispatcher;

final readonly class NewsletterService
{
    public function __construct(
        private JobDispatcher $jobs,
    ) {}

    public function send(int $issueId): void
    {
        if (!$this->jobs->isAvailable()) {
            return;
        }

        $this->jobs->dispatch(new SendNewsletter($issueId), delay: 60);
    }
}
```

With the helper:

```php
use function Studiometa\Foehn\dispatch;

dispatch(new SendNewsletter($issueId));
```

## Related

- [Guide: Jobs](/guide/jobs)
- [#[AsJob]](./as-job)
- [Helpers](./helpers)
