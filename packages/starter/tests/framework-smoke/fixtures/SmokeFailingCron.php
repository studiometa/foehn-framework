<?php

declare(strict_types=1);

namespace App\Jobs;

use LogicException;
use Studiometa\Foehn\Attributes\AsCron;

/**
 * A cron that `ReportingTest` copies into `theme/app/Jobs/` for its file.
 *
 * It always fails, and asks for a Sentry cron monitor. It runs on 1 January only, so
 * that no queue run takes it: the test runs its action with
 * `wp action-scheduler action run`. The starter does not install sentry/sentry, so the
 * monitor sends nothing.
 */
#[AsCron('0 0 1 1 *', group: 'smoke', monitor: true)]
final class SmokeFailingCron
{
    public function __invoke(): void
    {
        throw new LogicException('Reporting smoke cron');
    }
}
