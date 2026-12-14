<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Benchmarks\Support;

use PhpBench\Attributes as Bench;
use RuntimeException;
use Studiometa\Foehn\Kernel;
use Tempest\Discovery\DiscoveryCacheStrategy;

/**
 * Discovery of one project: a full scan against a restore from the discovery cache.
 *
 * One revolution is the discovery of one request: DiscoveryRunner::getDiscoveries(),
 * which the kernel calls through runEarlyDiscoveries() on `after_setup_theme`, minus
 * apply(). It includes the check of the fingerprint (composer.lock hashed) and of
 * stale entries, Tempest's two-pass build (scan, or restore from the PhpFilesAdapter
 * files), the opt-in hooks of FoehnConfig and the sort of the items.
 *
 * Left out: apply() (the registration with WordPress, which is the same work after a
 * scan and after a restore), the kernel boot, and the loading of the classes. The
 * process has loaded every class before the first revolution (WordPress booted the
 * kernel, and the warm-up scanned). In PHP-FPM, a request loads them from OPcache.
 */
abstract class DiscoveryCase
{
    private DiscoveryRunners $runners;

    abstract protected function project(): string;

    public function setUp(): void
    {
        // PHPBench turns the garbage collector off. A request has it on, and each
        // revolution leaves a container full of cycles.
        gc_enable();

        $app = Kernel::getInstance()->getAppPath();
        $this->runners = new DiscoveryRunners($app, '/bench/cache/discovery/' . $this->project());
        $this->runners->warm();

        $scanned = DiscoveryRunners::counts($this->runners->discover(DiscoveryCacheStrategy::NONE));
        $restored = DiscoveryRunners::counts($this->runners->discover(DiscoveryCacheStrategy::FULL));

        if ($scanned !== $restored) {
            throw new RuntimeException('A scan and a restore found different items.');
        }
    }

    /**
     * No cache: what a site with the cache off does on each request.
     */
    #[Bench\BeforeMethods('setUp')]
    #[Bench\Warmup(2)]
    #[Bench\Revs(20)]
    #[Bench\Iterations(20)]
    public function benchScan(): void
    {
        $this->runners->discover(DiscoveryCacheStrategy::NONE);
    }

    /**
     * Cache `full`, written before: what the starter does in production.
     */
    #[Bench\BeforeMethods('setUp')]
    #[Bench\Warmup(20)]
    #[Bench\Revs(200)]
    #[Bench\Iterations(20)]
    public function benchRestore(): void
    {
        $this->runners->discover(DiscoveryCacheStrategy::FULL);
    }

    /**
     * The part of both subjects above that does not depend on the cache: the list of
     * locations, from the root composer.json and vendor/composer/installed.json. The
     * kernel computes it once per request, for the config files and for discovery.
     */
    #[Bench\BeforeMethods('setUp')]
    #[Bench\Warmup(20)]
    #[Bench\Revs(500)]
    #[Bench\Iterations(20)]
    public function benchLocations(): void
    {
        $this->runners->locations();
    }
}
