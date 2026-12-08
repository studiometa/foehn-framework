<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Jobs;

/**
 * One run of an `#[AsJob]` handler or an `#[AsCron]` class, as a tracer sees it.
 *
 * `JobRunner` makes it for each run and gives it to each TracesJobs reporter.
 */
final readonly class JobRun
{
    /**
     * @param 'job'|'cron' $source
     * @param string $className The handler class or the cron class. When nothing is registered for the run: the class of the job, or the hook.
     * @param string $hook The hook that Action Scheduler fired
     * @param string|null $group The Action Scheduler group, or null when nothing is registered for the run
     * @param int|null $actionId The ID of the Action Scheduler action, or null outside an action
     * @param CronMonitor|null $monitor The cron monitor that `#[AsCron(monitor: ...)]` asks for
     */
    public function __construct(
        public string $source,
        public string $className,
        public string $hook,
        public ?string $group = null,
        public ?int $actionId = null,
        public ?CronMonitor $monitor = null,
    ) {}
}
