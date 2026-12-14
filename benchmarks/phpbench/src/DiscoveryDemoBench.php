<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Benchmarks;

use Studiometa\Foehn\Benchmarks\Support\DiscoveryCase;

// WordPress with the demo theme and its plugins, in the global scope (see load-wordpress.php).
$foehnBenchProject = 'demo';
require_once __DIR__ . '/../load-wordpress.php';

/**
 * Discovery of the demo: Føhn, the add-ons acf, places and search, and an app
 * directory that uses each feature.
 */
final class DiscoveryDemoBench extends DiscoveryCase
{
    protected function project(): string
    {
        return 'demo';
    }
}
