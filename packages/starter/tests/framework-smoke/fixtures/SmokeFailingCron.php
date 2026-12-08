<?php

declare(strict_types=1);

namespace App\Jobs;

use LogicException;
use Studiometa\Foehn\Attributes\AsCron;

/**
 * A cron that `ReportingTest` copies into `theme/app/Jobs/` for its file.
 *
 * It always fails. It runs on 1 January only, so that no queue run takes it: the test
 * runs its action with `wp action-scheduler action run`.
 */
#[AsCron('0 0 1 1 *', group: 'smoke')]
final class SmokeFailingCron
{
    public function __invoke(): void
    {
        throw new LogicException('Reporting smoke cron');
    }
}
