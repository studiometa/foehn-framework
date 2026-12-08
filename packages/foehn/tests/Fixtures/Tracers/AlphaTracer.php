<?php

declare(strict_types=1);

namespace Tests\Fixtures\Tracers;

use RuntimeException;
use Studiometa\Foehn\Contracts\ExceptionReporter;
use Studiometa\Foehn\Contracts\TracesJobs;
use Studiometa\Foehn\Jobs\JobRun;
use Throwable;

/**
 * A reporter that traces runs, and logs when the trace starts and ends. It misbehaves
 * as `TraceLog::$failure` says.
 */
final class AlphaTracer implements ExceptionReporter, TracesJobs
{
    public function report(Throwable $e, array $context): void
    {
        TraceLog::$events[] = 'alpha report ' . $e->getMessage();
    }

    public function trace(JobRun $run, callable $work): void
    {
        TraceLog::$events[] = sprintf(
            'alpha begin %s %s %s %s %s %s',
            $run->source,
            $run->className,
            $run->hook,
            $run->group ?? '-',
            $run->actionId ?? '-',
            $run->monitor?->slug ?? '-',
        );

        if (TraceLog::$failure === 'before') {
            throw new RuntimeException('Alpha failed before');
        }

        if (TraceLog::$failure === 'skip') {
            return;
        }

        try {
            $work();
            TraceLog::$events[] = 'alpha end ok';
        } catch (Throwable $e) {
            TraceLog::$events[] = 'alpha end error';

            if (TraceLog::$failure !== 'swallow') {
                throw $e;
            }
        }

        if (TraceLog::$failure === 'after') {
            throw new RuntimeException('Alpha failed after');
        }
    }
}
