<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Benchmarks;

use Studiometa\Foehn\Benchmarks\Support\DiscoveryCase;

// WordPress with the starter theme, in the global scope (see load-wordpress.php).
$foehnBenchProject = 'starter';
require_once __DIR__ . '/../load-wordpress.php';

/**
 * Discovery of the starter: the Føhn package and the theme's app directory.
 */
final class DiscoveryStarterBench extends DiscoveryCase
{
    protected function project(): string
    {
        return 'starter';
    }
}
