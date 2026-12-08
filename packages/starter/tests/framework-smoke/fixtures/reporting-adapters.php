<?php

declare(strict_types=1);

use Studiometa\Foehn\Discovery\DiscoveryRunner;
use Studiometa\Foehn\Discovery\ExceptionReporterDiscovery;

use function Studiometa\Foehn\app;
use function Studiometa\Foehn\report;

/**
 * The reporters that discovery found, and a report through them, in a real WordPress.
 *
 * Run by `ReportingTest` through `wp eval-file`. Prints one line of JSON, after the
 * report: a fatal error in an adapter prints nothing.
 */

$discovery = app(DiscoveryRunner::class)->getDiscoveries()[ExceptionReporterDiscovery::class] ?? null;
$reporters = [];

foreach ($discovery?->getItems() ?? [] as $item) {
    $reporters[] = $item['className'];
}

sort($reporters);

report(new RuntimeException('Reporting smoke adapters'));

echo json_encode([
    'sentry' => class_exists('Sentry\SentrySdk'),
    'openTelemetry' => class_exists('OpenTelemetry\API\Globals'),
    'reporters' => $reporters,
]);
