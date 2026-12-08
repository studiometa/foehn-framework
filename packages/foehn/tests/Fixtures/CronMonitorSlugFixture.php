<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use Studiometa\Foehn\Attributes\AsCron;

#[AsCron('0 3 * * *', group: 'imports', monitor: 'nightly-import')]
final class CronMonitorSlugFixture
{
    public function __invoke(): void
    {
        // Import the products at night, with a Sentry cron monitor of its own slug
    }
}
