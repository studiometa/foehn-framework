<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Contracts;

use Studiometa\Foehn\Jobs\JobRun;

/**
 * Traces each run of an `#[AsJob]` handler or an `#[AsCron]` class: a transaction, a
 * span or a cron check-in in an error tracker.
 *
 * Only a discovered ExceptionReporter is a tracer: `Jobs\JobRunner` asks
 * `Errors\Reporting` for the reporters that also implement this interface. The Sentry
 * and OpenTelemetry adapters implement both. With no such reporter, a run is not traced.
 *
 * The exception of the run reaches the reporters inside the trace, so an error event
 * links to the transaction or the span of its run.
 */
interface TracesJobs
{
    /**
     * Call the work once, inside the trace of the run, and throw its exception again.
     *
     * @param callable(): void $work
     */
    public function trace(JobRun $run, callable $work): void;
}
