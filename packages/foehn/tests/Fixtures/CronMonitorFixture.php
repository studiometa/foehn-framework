<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use Studiometa\Foehn\Attributes\AsCron;
use Studiometa\Foehn\Jobs\CronInterval;

#[AsCron(CronInterval::Hourly, monitor: true)]
final class CronMonitorFixture
{
    public function __invoke(): void
    {
        // Import the products, with a Sentry cron monitor
    }
}
