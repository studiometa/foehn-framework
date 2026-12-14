<?php

/**
 * Check, before the benchmark, that the runners of the benchmark discover what the
 * kernel of the site discovered: the same locations and the same item count for
 * each discovery, with a scan and with a restore.
 *
 *   php check.php starter|demo
 */

declare(strict_types=1);

use Studiometa\Foehn\Benchmarks\Support\DiscoveryRunners;
use Studiometa\Foehn\Discovery\DiscoveryLocations;
use Studiometa\Foehn\Discovery\DiscoveryRunner;
use Studiometa\Foehn\Kernel;
use Tempest\Discovery\DiscoveryCacheStrategy;

require dirname(__DIR__) . '/bootstrap.php';

$foehnBenchProject = $argv[1] ?? '';
require dirname(__DIR__) . '/load-wordpress.php';

$kernelCounts = DiscoveryRunners::counts(Kernel::get(DiscoveryRunner::class));

$runners = new DiscoveryRunners(Kernel::getInstance()->getAppPath(), '/bench/cache/check/' . $foehnBenchProject);
$runners->warm();
$scan = $runners->discover(DiscoveryCacheStrategy::NONE);
$scanCounts = DiscoveryRunners::counts($scan);
$restoreCounts = DiscoveryRunners::counts($runners->discover(DiscoveryCacheStrategy::FULL));
$runners->clear();

$locations = new DiscoveryLocations(Kernel::getInstance()->getAppPath());

printf("%s: %d locations, %d discoveries, %d items, %d problems\n", $foehnBenchProject, count($locations->all()), count($scanCounts), array_sum($scanCounts), count($scan->problems()));

foreach ($locations->all() as $location) {
    printf("  %s %s\n", $location->isVendor() ? 'vendor' : 'app   ', $location->path);
}

foreach ($scanCounts as $class => $count) {
    if ($count > 0) {
        printf("  %4d %s\n", $count, $class);
    }
}

if ($scanCounts !== $restoreCounts || $scanCounts !== $kernelCounts) {
    fwrite(STDERR, "The counts differ: scan, restore and the kernel of the site must agree.\n");
    fwrite(STDERR, json_encode(['kernel' => $kernelCounts, 'scan' => $scanCounts, 'restore' => $restoreCounts], JSON_PRETTY_PRINT) . "\n");
    exit(1);
}
