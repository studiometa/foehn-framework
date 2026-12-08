<?php

declare(strict_types=1);

use Studiometa\Foehn\Jobs\JobRegistry;

use function Studiometa\Foehn\app;

/**
 * The Sentry cron monitor that discovery registered for the failing fixture cron, in a
 * real WordPress.
 *
 * Run by `ReportingTest` through `wp eval-file`. Prints one line of JSON.
 */

$monitor = app(JobRegistry::class)->getCrons('foehn/app/jobs/smoke_failing_cron')[0]['monitor'] ?? null;

echo json_encode(
    $monitor === null
        ? null
        : [
            'slug' => $monitor->slug,
            'intervalSeconds' => $monitor->intervalSeconds,
            'expression' => $monitor->expression,
        ],
);
