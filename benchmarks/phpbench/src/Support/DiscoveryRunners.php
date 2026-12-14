<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Benchmarks\Support;

use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use ReflectionClassConstant;
use RuntimeException;
use Studiometa\Foehn\Config\ConfigLoader;
use Studiometa\Foehn\Config\DatabaseExportConfig;
use Studiometa\Foehn\Config\DiscoveryConfig;
use Studiometa\Foehn\Config\ErrorsConfig;
use Studiometa\Foehn\Config\FoehnConfig;
use Studiometa\Foehn\Config\ImageConfig;
use Studiometa\Foehn\Config\LoggerConfig;
use Studiometa\Foehn\Config\PageCacheConfig;
use Studiometa\Foehn\Config\PrepublishChecksConfig;
use Studiometa\Foehn\Config\ProxyCacheConfig;
use Studiometa\Foehn\Config\RestConfig;
use Studiometa\Foehn\Config\TimberConfig;
use Studiometa\Foehn\Config\TraceConfig;
use Studiometa\Foehn\Discovery\DiscoveryFingerprint;
use Studiometa\Foehn\Discovery\DiscoveryLocations;
use Studiometa\Foehn\Discovery\DiscoveryRunner;
use Studiometa\Foehn\Kernel;
use Studiometa\Foehn\Logging\ErrorLogLogger;
use Symfony\Component\Cache\Adapter\PhpFilesAdapter;
use Tempest\Container\Container;
use Tempest\Container\GenericContainer;
use Tempest\Discovery\DiscoveryCache;
use Tempest\Discovery\DiscoveryCacheStrategy;

/**
 * Build a DiscoveryRunner as the kernel does on each request, in a new container.
 *
 * The same services as Kernel::registerCoreServices() for discovery: the configs
 * (the defaults, then the `*.config.php` files of the project), the locations, the
 * PhpFilesAdapter pool with the kernel's cache namespace, the DiscoveryCache and
 * the fingerprint. Everything that does not serve discovery (error recorder,
 * tracer, page cache, Timber) is left out.
 *
 * Each call gives new objects, as a new request does: a new container (so new
 * discovery instances and a new DiscoveryProblems), new locations (installed.json
 * read again) and a new fingerprint (composer.lock hashed again). The config
 * objects are built once: reading the config files is kernel boot, not discovery.
 */
final class DiscoveryRunners
{
    /** @var list<object> */
    private array $configs = [];

    private string $cacheNamespace;

    public function __construct(
        private readonly string $appPath,
        private readonly string $cachePath,
    ) {
        // The kernel's own value, so the cache shape follows the code under test.
        $this->cacheNamespace = (string) new ReflectionClassConstant(Kernel::class, 'DISCOVERY_CACHE_VERSION')->getValue();

        // Kernel::registerConfigs(): the defaults first, then the config files.
        $this->configs = [
            new FoehnConfig(),
            new DiscoveryConfig(),
            new ImageConfig(),
            new LoggerConfig(),
            new ErrorsConfig(),
            new TraceConfig(),
            new PrepublishChecksConfig(),
            new TimberConfig(),
            new RestConfig(),
            new PageCacheConfig(),
            new DatabaseExportConfig(),
            new ProxyCacheConfig(),
        ];

        $loader = new ConfigLoader(new GenericContainer());

        foreach ($loader->find(new DiscoveryLocations($this->appPath)->all()) as $path) {
            $config = require $path;

            if (is_object($config)) {
                $this->configs[] = $config;
            }
        }
    }

    /**
     * A runner for one request, with the given cache strategy.
     */
    public function create(DiscoveryCacheStrategy $strategy): DiscoveryRunner
    {
        $container = new GenericContainer();
        GenericContainer::setInstance($container);
        $container->singleton(Container::class, $container);

        foreach ($this->configs as $config) {
            $container->config($config);
        }

        // The strategy under test, and a cache folder of the benchmark: the site's
        // own cache (wp-content/cache/foehn/discovery) is not touched.
        $container->config(new DiscoveryConfig(cacheStrategy: $strategy, cachePath: $this->cachePath));

        $locations = new DiscoveryLocations($this->appPath);
        $container->singleton(DiscoveryLocations::class, static fn() => $locations);

        $container->singleton(LoggerInterface::class, static function () use ($container): LoggerInterface {
            $logger = $container->get(LoggerConfig::class)->logger;

            return $logger === null ? new ErrorLogLogger() : $container->get($logger);
        });

        $pool = new PhpFilesAdapter(namespace: $this->cacheNamespace, directory: $this->cachePath);
        $container->singleton(CacheItemPoolInterface::class, static fn() => $pool);

        $cache = new DiscoveryCache($strategy, $pool);
        $fingerprint = new DiscoveryFingerprint($locations);
        $container->singleton(DiscoveryFingerprint::class, static fn() => $fingerprint);

        $runner = new DiscoveryRunner($container, $cache, $pool, $locations, $container->get(FoehnConfig::class), $fingerprint);
        $container->singleton(DiscoveryRunner::class, static fn() => $runner);

        return $runner;
    }

    /**
     * Run the discovery of one request, then give the global container back to the
     * kernel of the site: a WordPress hook that fires later (on `shutdown`, for
     * example) resolves its services through it.
     */
    public function discover(DiscoveryCacheStrategy $strategy): DiscoveryRunner
    {
        $runner = $this->create($strategy);

        try {
            $runner->getDiscoveries();
        } finally {
            GenericContainer::setInstance(Kernel::container());
        }

        return $runner;
    }

    /**
     * Empty the cache folder, then fill it with one full scan.
     */
    public function warm(): void
    {
        $this->clear();
        $this->discover(DiscoveryCacheStrategy::FULL);

        $runner = $this->discover(DiscoveryCacheStrategy::FULL);

        foreach (new DiscoveryLocations($this->appPath)->all() as $location) {
            if (!$runner->wasRestoredFromCache($location)) {
                throw new RuntimeException(sprintf('Location %s was not restored from the cache.', $location->path));
            }
        }
    }

    /**
     * The discovery locations, computed as a new request does.
     *
     * @return list<\Tempest\Discovery\DiscoveryLocation>
     */
    public function locations(): array
    {
        return new DiscoveryLocations($this->appPath)->all();
    }

    public function clear(): void
    {
        new PhpFilesAdapter(namespace: $this->cacheNamespace, directory: $this->cachePath)->clear();
    }

    /**
     * Item count per discovery class, to check that a scan and a restore agree.
     *
     * @return array<string, int>
     */
    public static function counts(DiscoveryRunner $runner): array
    {
        $counts = [];

        foreach ($runner->getDiscoveries() as $class => $discovery) {
            $counts[$class] = count($discovery->getItems());
        }

        ksort($counts);

        return $counts;
    }
}
