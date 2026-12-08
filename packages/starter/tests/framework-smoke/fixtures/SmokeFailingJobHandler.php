<?php

declare(strict_types=1);

namespace App\Jobs;

use RuntimeException;
use Studiometa\Foehn\Attributes\AsJob;

/**
 * A job handler that `ReportingTest` copies into `theme/app/Jobs/` for its file.
 *
 * It always fails, so the test can see the exception reach the reporter and Action
 * Scheduler mark the action failed.
 */
#[AsJob(group: 'smoke')]
final class SmokeFailingJobHandler
{
    public function __invoke(SmokeFailingJob $job): void
    {
        throw new RuntimeException($job->message);
    }
}
