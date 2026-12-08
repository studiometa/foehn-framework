<?php

declare(strict_types=1);

namespace Tests\Fixtures\Tracers;

use Studiometa\Foehn\Contracts\ExceptionReporter;
use Studiometa\Foehn\Contracts\TracesJobs;
use Studiometa\Foehn\Jobs\JobRun;
use Throwable;

/**
 * A second reporter that traces runs, to show the order of the traces.
 */
final class BetaTracer implements ExceptionReporter, TracesJobs
{
    public function report(Throwable $e, array $context): void
    {
        TraceLog::$events[] = 'beta report ' . $e->getMessage();
    }

    public function trace(JobRun $run, callable $work): void
    {
        TraceLog::$events[] = 'beta begin';

        try {
            $work();
            TraceLog::$events[] = 'beta end ok';
        } catch (Throwable $e) {
            TraceLog::$events[] = 'beta end error';

            throw $e;
        }
    }
}
