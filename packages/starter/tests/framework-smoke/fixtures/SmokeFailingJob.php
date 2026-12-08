<?php

declare(strict_types=1);

namespace App\Jobs;

/**
 * A job that `ReportingTest` copies into `theme/app/Jobs/` for its file.
 * `SmokeFailingJobHandler` throws with its message.
 */
final readonly class SmokeFailingJob
{
    public function __construct(
        public string $message,
    ) {}
}
