<?php

declare(strict_types=1);

namespace Studiometa\Foehn;

use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Studiometa\Foehn\Admin\AdminBar;
use Studiometa\Foehn\Admin\CacheActions;
use Studiometa\Foehn\Admin\Dashboard;
use Studiometa\Foehn\Blocks\AllowedBlocks;
use Studiometa\Foehn\Blocks\BlockEditorAssets;
use Studiometa\Foehn\Blocks\BlockSchedule;
use Studiometa\Foehn\Blocks\PrepublishChecks;
use Studiometa\Foehn\Cache\TransientCache;
use Studiometa\Foehn\Config\AllowedBlocksConfig;
use Studiometa\Foehn\Config\ConfigLoader;
use Studiometa\Foehn\Config\DatabaseExportConfig;
use Studiometa\Foehn\Config\DiscoveryConfig;
use Studiometa\Foehn\Config\ErrorsConfig;
use Studiometa\Foehn\Config\FoehnConfig;
use Studiometa\Foehn\Config\ImageConfig;
use Studiometa\Foehn\Config\LoggerConfig;
use Studiometa\Foehn\Config\PageCacheConfig;
use Studiometa\Foehn\Config\PageCacheStorage;
use Studiometa\Foehn\Config\PrepublishChecksConfig;
use Studiometa\Foehn\Config\ProxyCacheConfig;
use Studiometa\Foehn\Config\RestConfig;
use Studiometa\Foehn\Config\TimberConfig;
use Studiometa\Foehn\Config\TraceConfig;
use Studiometa\Foehn\Console\ClassFileGenerator;
use Studiometa\Foehn\Console\ProjectConventions;
use Studiometa\Foehn\Console\WpCli;
use Studiometa\Foehn\Contracts\CacheInterface;
use Studiometa\Foehn\Contracts\ImageTransformer;
use Studiometa\Foehn\Contracts\JobDispatcher;
use Studiometa\Foehn\Contracts\ViewEngineInterface;
use Studiometa\Foehn\Cron\Heartbeat;
use Studiometa\Foehn\Cron\HeartbeatEvent;
use Studiometa\Foehn\DebugLog\DebugLog;
use Studiometa\Foehn\Discovery\BootCache;
use Studiometa\Foehn\Discovery\DiscoveryFingerprint;
use Studiometa\Foehn\Discovery\DiscoveryLocations;
use Studiometa\Foehn\Discovery\DiscoveryRunner;
use Studiometa\Foehn\Discovery\InstalledPackages;
use Studiometa\Foehn\Errors\BrowserErrorScript;
use Studiometa\Foehn\Errors\BrowserErrorStore;
use Studiometa\Foehn\Errors\EntryBuilder;
use Studiometa\Foehn\Errors\ErrorLog;
use Studiometa\Foehn\Errors\ErrorRecorder;
use Studiometa\Foehn\Errors\Reporting;
use Studiometa\Foehn\Errors\SourcePaths;
use Studiometa\Foehn\Errors\WpCliLogger;
use Studiometa\Foehn\Icons\ThemeIcons;
use Studiometa\Foehn\Images\NullTransformer;
use Studiometa\Foehn\Indexing\IndexingProtection;
use Studiometa\Foehn\Integrations\RankMath\RankMath;
use Studiometa\Foehn\Integrations\RankMath\RedirectionPurger;
use Studiometa\Foehn\Jobs\ActionSchedulerJobDispatcher;
use Studiometa\Foehn\Jobs\JobRegistry;
use Studiometa\Foehn\Logging\ErrorLogLogger;
use Studiometa\Foehn\PageCache\BucketStore;
use Studiometa\Foehn\PageCache\Bypass;
use Studiometa\Foehn\PageCache\CanonicalRedirect;
use Studiometa\Foehn\PageCache\Invalidator;
use Studiometa\Foehn\PageCache\PageStore;
use Studiometa\Foehn\PageCache\Purger;
use Studiometa\Foehn\PageCache\Recorder;
use Studiometa\Foehn\PageCache\ScheduledPurge;
use Studiometa\Foehn\PageCache\ScheduleRecorder;
use Studiometa\Foehn\PageCache\ScheduleStore;
use Studiometa\Foehn\PageCache\SpeculationRules;
use Studiometa\Foehn\PageCache\Store;
use Studiometa\Foehn\PageCache\Warmer;
use Studiometa\Foehn\ProxyCache\DeletedMediaPurge;
use Studiometa\Foehn\ProxyCache\UploadsProxyCache;
use Studiometa\Foehn\Trace\RequestTrace;
use Studiometa\Foehn\Trace\RequestTracer;
use Studiometa\Foehn\Trace\TraceStore;
use Studiometa\Foehn\Translations\TextDomain;
use Studiometa\Foehn\Verification\Updates\DiagnosticsCollector;
use Studiometa\Foehn\Views\ContextProviderRegistry;
use Studiometa\Foehn\Views\Sections\SectionCollector;
use Studiometa\Foehn\Views\Sections\SectionRenderer;
use Studiometa\Foehn\Views\Sections\SectionRequest;
use Studiometa\Foehn\Views\Sections\SectionResponse;
use Studiometa\Foehn\Views\TimberViewEngine;
use Studiometa\Foehn\Views\TwigCache;
use Symfony\Component\Cache\Adapter\PhpFilesAdapter;
use Tempest\Container\Container;
use Tempest\Container\GenericContainer;
use Tempest\Discovery\DiscoveryCache;
use Timber\Timber;

/**
 * The main kernel that bootstraps Foehn.
 */
final class Kernel
{
    /**
     * Shape version of the cached discovery items.
     *
     * Bump this whenever an attribute's promoted constructor or the keys of a
     * discovery's items change: a cache written against the old shape is then
     * ignored instead of restored.
     */
    private const DISCOVERY_CACHE_VERSION = 'foehn.discovery.v4';

    private static ?self $instance = null;

    private Container $container;

    private bool $booted = false;

    /**
     * @param string $appPath Path to the app directory to scan for discovery
     */
    private function __construct(
        private readonly string $appPath,
    ) {}

    /**
     * Boot the kernel.
     *
     * The configuration comes from the `*.config.php` files of the discovery
     * locations: see ConfigLoader.
     *
     * @param string $appPath Path to the app directory to scan for discovery
     */
    public static function boot(string $appPath): self
    {
        if (self::$instance !== null) {
            return self::$instance;
        }

        self::$instance = new self($appPath);
        self::$instance->bootstrap();

        return self::$instance;
    }

    /**
     * Get the kernel instance.
     *
     * @throws RuntimeException If the kernel has not been booted
     */
    public static function getInstance(): self
    {
        if (self::$instance === null) {
            throw new RuntimeException('Kernel not booted. Call Kernel::boot() first.');
        }

        return self::$instance;
    }

    /**
     * Get the container instance.
     */
    public static function container(): Container
    {
        return self::getInstance()->container;
    }

    /**
     * Get a service from the container.
     *
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    public static function get(string $class): object
    {
        return self::container()->get($class);
    }

    /**
     * Get the app path.
     */
    public function getAppPath(): string
    {
        return $this->appPath;
    }

    /**
     * Check if the kernel has been booted.
     */
    public function isBooted(): bool
    {
        return $this->booted;
    }

    /**
     * Reset the kernel instance (for testing purposes).
     *
     * @internal
     */
    public static function reset(): void
    {
        self::$instance = null;
    }

    /**
     * Bootstrap the kernel.
     */
    private function bootstrap(): void
    {
        // Initialize the DI container
        $this->initializeContainer();

        // Register core services
        $this->registerCoreServices();

        // Start recording diagnostics, before anything else Foehn does can raise one
        $this->startDiagnostics();

        // Before the recorder and the tracer: a signed request turns both on, and its
        // errors carry its id from the start
        $signed =
            PHP_SAPI !== 'cli' && RequestTracer::beginSigned($this->container->get(RequestTrace::class), $_SERVER);

        // Before the rest, for the same reason as diagnostics: an error in Timber or in
        // a lifecycle hook belongs in the error log
        $this->startErrorRecorder($signed);

        // Before discovery registers the controllers and blocks the trace reports
        $this->startRequestTracer($signed);

        // Initialize Timber
        $this->initializeTimber();

        // Hook into WordPress lifecycle
        $this->registerWordPressHooks();
    }

    /**
     * Initialize the DI container.
     *
     * Creates a standalone Tempest GenericContainer without booting the full
     * Tempest framework. Foehn manages its own discovery lifecycle via
     * DiscoveryRunner, so we only need the container for autowiring.
     */
    private function initializeContainer(): void
    {
        $this->container = new GenericContainer();

        GenericContainer::setInstance($this->container);
    }

    /**
     * Register core services in the container.
     */
    private function registerCoreServices(): void
    {
        // Register the kernel itself
        $this->container->singleton(self::class, fn() => $this);

        // Where classes and config files are looked for. Registered before the
        // configs because reading a config file needs the locations, and choosing
        // how discovery caches needs the config.
        $this->container->singleton(DiscoveryLocations::class, fn() => new DiscoveryLocations($this->appPath));

        // One per process, so `discovery:status` shows the values the runner compared.
        // Registered here because the boot cache, read before the configs, needs it.
        $this->container->singleton(
            DiscoveryFingerprint::class,
            fn() => new DiscoveryFingerprint($this->container->get(DiscoveryLocations::class)),
        );

        $this->container->singleton(BootCache::class, fn() => BootCache::inContentDirectory(
            $this->appPath,
            $this->container->get(DiscoveryFingerprint::class),
        ));

        // Resolve and register configurations
        $this->registerConfigs();

        // Register infrastructure services
        $this->registerInfrastructureServices();

        $this->registerLogger();

        // Registered whether or not browser errors are recorded: `wp foehn errors
        // --browser` reads and clears the store on a site that has just turned them off.
        $this->container->singleton(BrowserErrorStore::class, static fn() => BrowserErrorStore::inContentDirectory());

        // Peer of the above rather than part of it: the operational controls read the
        // cache but are not part of serving it, and `registerInfrastructureServices()` is
        // already long enough that a reader scrolling it loses track of which service
        // belongs to what.
        $this->registerAdminServices();
    }

    /**
     * Register the default configs, then the config files of the project.
     */
    private function registerConfigs(): void
    {
        // Defaults first, so that a project only writes the config files it cares
        // about. A config file replaces the default of its own class only.
        $this->container->config(new FoehnConfig());
        $this->container->config(new DiscoveryConfig());
        $this->container->config(new ImageConfig());
        $this->container->config(new LoggerConfig());
        $this->container->config(new ErrorsConfig());
        $this->container->config(new TraceConfig());
        $this->container->config(new PrepublishChecksConfig());
        $this->container->config(new AllowedBlocksConfig());
        $this->container->config(new TimberConfig());
        $this->container->config(new RestConfig());
        $this->container->config(new PageCacheConfig());
        $this->container->config(new DatabaseExportConfig());
        $this->container->config(new ProxyCacheConfig());

        // The boot cache keeps the locations and the config files, so that a request
        // does not read Composer's `installed.json` and walk each location for them.
        // The config files decide whether the discovery cache is on, so the boot cache
        // is checked after they are read: written when the cache is on, deleted when
        // it is off.
        $locations = $this->container->get(DiscoveryLocations::class);
        $bootCache = $this->container->get(BootCache::class);
        $loader = new ConfigLoader($this->container, new InstalledPackages($locations));
        $cached = $bootCache->read();

        if ($cached !== null) {
            $locations->restore($cached['locations']);
        }

        // Taken before the scan: a directory that changes during the scan makes the
        // boot cache stale.
        $scannedAt = time();
        $configFiles = $cached['configFiles'] ?? $loader->find($locations->all());
        $loader->loadFiles($configFiles);

        if (!$this->container->get(DiscoveryConfig::class)->isCacheEnabled()) {
            $bootCache->clear();

            return;
        }

        if ($cached === null) {
            $bootCache->write($locations->all(), $configFiles, $scannedAt);
        }
    }

    /**
     * Bind the PSR-3 logger: the class of `LoggerConfig`, made by the container, or
     * `ErrorLogLogger`. Føhn and a project ask the interface for the same one.
     */
    private function registerLogger(): void
    {
        $this->container->singleton(LoggerInterface::class, function (): LoggerInterface {
            $logger = $this->container->get(LoggerConfig::class)->logger;

            return $logger === null ? new ErrorLogLogger() : $this->container->get($logger);
        });
    }

    /**
     * Register infrastructure services (cache, discovery, views, etc.).
     */
    private function registerInfrastructureServices(): void
    {
        $this->container->singleton(CacheInterface::class, static fn() => new TransientCache());

        // The discovery cache stores attribute instances, which var_export()s back
        // through a constructor-less hydration. An attribute whose promoted
        // constructor changed would come back with properties the new code does not
        // expect, so the pool namespace carries a shape version: bump it and every
        // cache written by an older Foehn is ignored rather than half-restored.
        $this->container->singleton(
            CacheItemPoolInterface::class,
            fn() => new PhpFilesAdapter(
                namespace: self::DISCOVERY_CACHE_VERSION,
                directory: $this->container->get(DiscoveryConfig::class)->getCachePath(),
            ),
        );

        $this->container->singleton(
            DiscoveryCache::class,
            fn() => new DiscoveryCache(
                $this->container->get(DiscoveryConfig::class)->cacheStrategy,
                $this->container->get(CacheItemPoolInterface::class),
            ),
        );

        $this->container->singleton(ClassFileGenerator::class, fn() => new ClassFileGenerator($this->appPath));
        $this->container->singleton(
            ProjectConventions::class,
            fn() => new ProjectConventions($this->appPath, $this->container->get(DiscoveryRunner::class)),
        );

        // The image transformer a project asked for, or none. Bound to the
        // interface so a template, a Twig function and the invalidation hooks all
        // receive the same one without naming a driver.
        $this->container->singleton(ImageTransformer::class, function (): ImageTransformer {
            $pilote = $this->container->get(ImageConfig::class)->transformer;

            if ($pilote === null || !is_a($pilote, ImageTransformer::class, true)) {
                return new NullTransformer();
            }

            return $this->container->get($pilote);
        });

        $this->container->singleton(
            DiscoveryRunner::class,
            fn() => new DiscoveryRunner(
                $this->container,
                $this->container->get(DiscoveryCache::class),
                $this->container->get(CacheItemPoolInterface::class),
                $this->container->get(DiscoveryLocations::class),
                $this->container->get(FoehnConfig::class),
                $this->container->get(DiscoveryFingerprint::class),
            ),
        );

        $this->container->singleton(
            BlockEditorAssets::class,
            fn() => new BlockEditorAssets(
                $this->container->get(DiscoveryRunner::class),
                $this->container->get(FoehnConfig::class),
            ),
        );
        // A singleton because it is one process's record: the collector the kernel starts
        // has to be the collector `wp foehn verify` reads back.
        $this->container->singleton(DiagnosticsCollector::class, static fn() => new DiagnosticsCollector());

        // Registered whether or not errors are recorded: `wp foehn errors` reads and
        // clears the log on a site that has just turned recording off.
        $this->container->singleton(ErrorLog::class, static fn() => ErrorLog::outsideWebRoot());

        // The theme's own code is the directory that holds the app directory.
        $this->container->singleton(SourcePaths::class, fn() => new SourcePaths(dirname($this->appPath)));

        $this->container->singleton(ErrorRecorder::class, function (): ErrorRecorder {
            $paths = $this->container->get(SourcePaths::class);
            $request = $this->container->get(RequestTrace::class);

            return new ErrorRecorder(
                $this->container->get(ErrorLog::class),
                new EntryBuilder($paths, $request),
                $paths,
                $request,
            );
        });

        // Registered whether or not requests are traced, for the same reason as the log.
        $this->container->singleton(TraceStore::class, static fn() => TraceStore::inContentDirectory());

        // Resolved when `wp foehn log` runs: wp-config.php has defined the constants it reads.
        $this->container->singleton(DebugLog::class, static fn() => DebugLog::fromWordPress());

        $this->container->singleton(
            RequestTracer::class,
            fn(): RequestTracer => new RequestTracer(
                $this->container->get(RequestTrace::class),
                $this->container->get(TraceStore::class),
                $this->container->get(SourcePaths::class),
            ),
        );

        $this->container->singleton(JobRegistry::class, static fn() => new JobRegistry());

        $this->container->singleton(
            JobDispatcher::class,
            fn() => new ActionSchedulerJobDispatcher($this->container->get(JobRegistry::class)),
        );

        $this->container->singleton(ContextProviderRegistry::class, static fn() => new ContextProviderRegistry());

        $this->container->singleton(
            ViewEngineInterface::class,
            fn() => new TimberViewEngine(
                $this->container->get(ContextProviderRegistry::class),
                $this->container->get(RequestTrace::class),
            ),
        );

        // SectionRequest and SectionCollector are request-scoped by the PHP process.
        // Explicit singleton bindings make the template controller and Twig extension
        // share the same selection and declarations.
        $this->container->singleton(SectionRequest::class, static fn() => new SectionRequest());
        $this->container->singleton(SectionCollector::class, static fn() => new SectionCollector());
        $this->container->singleton(
            SectionRenderer::class,
            fn() => new SectionRenderer($this->container->get(ViewEngineInterface::class)),
        );

        // Registered whether or not the cache is on, because `wp foehn cache:clear`
        // and `cache:status` have to work on a site that has just turned it off.
        $this->container->singleton(PageStore::class, function (): PageStore {
            $config = $this->container->get(PageCacheConfig::class);

            return $config->storage === PageCacheStorage::Bucket
                ? BucketStore::forUploads($config)
                : new Store($config);
        });

        // The single runtime entry point for deletion — WP-CLI, the WordPress
        // invalidation hooks and the admin controls all go through it. A singleton for
        // the same reason as the store above: files an earlier release left behind stay
        // removable on a site that has since turned the cache off.
        $this->container->singleton(
            Invalidator::class,
            fn() => new Invalidator(
                $this->container->get(PageCacheConfig::class),
                $this->container->get(PageStore::class),
                $this->container->get(JobDispatcher::class),
            ),
        );

        // A singleton on every site, production included, so production verification can
        // ask it whether it is active and be told no. The instance is inert there: it
        // registers nothing unless the environment is something other than production.
        $this->container->singleton(IndexingProtection::class, static fn() => new IndexingProtection());

        $this->container->singleton(Bypass::class, fn() => new Bypass($this->container->get(PageCacheConfig::class)));

        // Below `Bypass`, because a section response asks it whether it is one the page
        // cache would store — which is what decides its `Cache-Control`.
        $this->container->singleton(
            SectionResponse::class,
            fn() => new SectionResponse(
                $this->container->get(SectionRequest::class),
                $this->container->get(Bypass::class),
            ),
        );

        $this->container->singleton(
            Recorder::class,
            fn() => new Recorder(
                $this->container->get(PageCacheConfig::class),
                $this->container->get(PageStore::class),
                $this->container->get(Bypass::class),
                new ScheduleRecorder($this->container->get(BlockSchedule::class), new ScheduleStore()),
            ),
        );

        $this->container->singleton(
            Purger::class,
            fn() => new Purger(
                $this->container->get(PageCacheConfig::class),
                $this->container->get(Invalidator::class),
                $this->container->get(Warmer::class),
                $this->container->get(JobDispatcher::class),
            ),
        );
    }

    /**
     * Start the diagnostics collector `wp foehn verify --profile=updates` reads.
     *
     * Under WP-CLI only, and as early as the container allows: everything raised after
     * this line is recorded, and everything before it — core loading, mu-plugins,
     * plugins — is not, whatever the command later reports. Deliberately before Timber
     * and before the lifecycle hooks, because both of those are code that can raise a
     * deprecation of its own and an update review wants to see it.
     *
     * Nothing is registered outside WP-CLI: an HTTP request would pay for an error
     * handler and three hooks that no command will ever read.
     */
    private function startDiagnostics(): void
    {
        if (!WpCli::isAvailable()) {
            return;
        }

        $this->container->get(DiagnosticsCollector::class)->start();
    }

    /**
     * Start writing errors to the log `wp foehn errors` reads, when the config asks
     * for it or the request is signed: by default in the `local` and `development`
     * environments only.
     *
     * Under WP-CLI, also put `WpCliLogger` in front of the WP-CLI logger when the
     * recorder runs or a reporter exists: WP-CLI 3 catches the `Exception` of a command
     * before PHP's exception handler, so in production a reporter gets it only there.
     * Asking for the reporters runs discovery now and not at `after_setup_theme`: only
     * under WP-CLI, and only when the recorder is off.
     */
    private function startErrorRecorder(bool $signed): void
    {
        $records = $signed || $this->container->get(ErrorsConfig::class)->recordsErrors();

        if ($records) {
            $this->container->get(ErrorRecorder::class)->start();
        }

        if (!WpCli::isAvailable()) {
            return;
        }

        $reporting = $this->container->get(Reporting::class);

        if ($records || $reporting->hasReporters()) {
            WpCliLogger::install($reporting);
        }
    }

    /**
     * Trace front-end requests for `wp foehn trace`, when the config asks for it or the
     * request is signed: by default in the `local` and `development` environments only.
     */
    private function startRequestTracer(bool $signed): void
    {
        if (!$signed && !$this->container->get(TraceConfig::class)->tracesRequests()) {
            return;
        }

        $this->container->get(RequestTracer::class)->start();
    }

    /**
     * Register the operational admin page, its handlers and the admin-bar controls.
     */
    private function registerAdminServices(): void
    {
        $this->container->singleton(Heartbeat::class, static fn() => new Heartbeat());

        // Registered whether or not the cache is on, for the same reason `Invalidator` is:
        // an operator switching it off is the one who needs the files an earlier release
        // left behind gone.
        $this->container->singleton(
            CacheActions::class,
            fn() => new CacheActions($this->container->get(Invalidator::class)),
        );

        $this->container->singleton(
            Dashboard::class,
            fn() => new Dashboard(
                $this->container->get(PageCacheConfig::class),
                $this->container->get(PageStore::class),
                $this->container->get(Heartbeat::class),
            ),
        );

        $this->container->singleton(AdminBar::class, static fn() => new AdminBar());
    }

    /**
     * Initialize Timber if available.
     */
    private function initializeTimber(): void
    {
        if (!class_exists(Timber::class)) {
            add_action('admin_notices', static function (): void {
                echo
                    '<div class="error"><p><strong>Foehn:</strong> Timber plugin is required but not active.</p></div>';
            });

            if (!is_admin()) {
                return;
            }

            return;
        }

        Timber::init();

        // Set Timber templates directory from config
        $timberConfig = $this->container->get(TimberConfig::class);
        Timber::$dirname = $timberConfig->templatesDir;

        // Priority 5, so that a project filter at the default priority can change the
        // cache options again.
        if ($timberConfig->cachesTwig()) {
            add_filter(
                'timber/twig/environment/options',
                $this->container->get(TwigCache::class)->environmentOptions(...),
                5,
            );
        }

        if ($timberConfig->shareTwigEnvironment) {
            add_filter('timber/twig/environment/shared', static fn(): bool => true);
        }

        add_filter('timber/context', static function (array $context): array {
            $context['site'] = new \Timber\Site();

            return $context;
        });
    }

    /**
     * Register WordPress lifecycle hooks.
     */
    private function registerWordPressHooks(): void
    {
        // Early phase: after_setup_theme
        add_action('after_setup_theme', $this->onAfterSetupTheme(...), 1);

        // Main phase: init
        add_action('init', $this->onInit(...), 1);

        // Late phase: wp_loaded
        add_action('wp_loaded', $this->onWpLoaded(...), 1);

        // Editor phase: ship the block editor registrar and the block definitions, and
        // the accessibility checks of the pre-publish panel. Always on — block authoring must not be opt-in like the classes in src/Hooks/.
        add_action('enqueue_block_editor_assets', $this->onEnqueueBlockEditorAssets(...));

        // Not part of registerPageCache(), and not gated on it: the framework emits URLs
        // with literal commas in every environment, and core redirects them away in every
        // environment. See CanonicalRedirect.
        new CanonicalRedirect()->register();

        // Not opt-in: with no list in AllowedBlocksConfig, the filter changes nothing.
        // See AllowedBlocks.
        $this->container->get(AllowedBlocks::class)->register();

        // Not in `FoehnConfig::hooks` either, and for a stronger reason than the redirect
        // above: an indexing guard nobody remembered to opt into is a staging site in the
        // search results. It adds nothing at all in production. See IndexingProtection.
        $this->container->get(IndexingProtection::class)->register();

        // Not opt-in: without it, the home URL of a theme stays in the default language.
        new Integrations\Polylang\HomeUrl()->register();

        // Not opt-in either: production verification fails a site whose heartbeat is
        // missing, and this event is what writes it. See HeartbeatEvent.
        new HeartbeatEvent()->register();

        // Not opt-in: block dates apply to every block, core blocks included. One instance,
        // because the render filter collects the next date a scheduled block changes state
        // and the page cache reads it on `shutdown`. See BlockSchedule.
        $schedule = new BlockSchedule($this->container->get(FoehnConfig::class));
        $this->container->singleton(BlockSchedule::class, $schedule);
        $schedule->register();

        // Not opt-in: the strings of the framework, such as the placeholder of a lazy
        // section, in the language of the page. See TextDomain.
        new TextDomain('foehn', dirname(__DIR__) . '/languages')->register();

        // Not opt-in: a theme that has `assets/icons/` has asked for its icons. See ThemeIcons.
        $this->container->get(ThemeIcons::class)->register();

        // The browser error collector, when ErrorsConfig::recordsBrowserErrors() says so.
        // Its endpoint is registered by discovery, on `rest_api_init`. See BrowserErrorScript.
        $this->container->get(BrowserErrorScript::class)->register();

        $this->registerAdminControls();
        $this->registerPageCache();
        $this->registerProxyCachePurge();
    }

    /**
     * Wire the operational admin page, its handlers and the admin-bar controls.
     *
     * Not in `FoehnConfig::hooks` and not gated on the page cache. These are not opt-in:
     * a project that had to enable the page it would read the cache's state on has no way
     * to find out that it needed to, and the clears have to keep working on a site that
     * has just switched caching off — the files from the release that had it on are still
     * there.
     */
    private function registerAdminControls(): void
    {
        $actions = $this->container->get(CacheActions::class);
        $actions->register();

        $dashboard = $this->container->get(Dashboard::class);
        $dashboard->register();

        $adminBar = $this->container->get(AdminBar::class);
        $adminBar->register();
    }

    /**
     * Wire the page cache, when a config file has asked for it.
     *
     * One switch, and nothing to add to `FoehnConfig::hooks`: the framework's own
     * `#[AsAction]` classes are opt-in by design, so page-cache hooks are wired here
     * instead — the way `enqueue_block_editor_assets` already is. The purger is wired
     * with the recorder rather than separately, because a cache that fills without
     * invalidating is the one failure mode worse than no cache at all.
     */
    private function registerPageCache(): void
    {
        $config = $this->container->get(PageCacheConfig::class);

        if (!$config->enabled || !$config->allowsEnvironment()) {
            return;
        }

        $recorder = $this->container->get(Recorder::class);
        $recorder->register();

        $purger = $this->container->get(Purger::class);
        $purger->register();

        // A scheduled block changes a page with no edit to purge on. See ScheduledPurge.
        new ScheduledPurge($this->container->get(Invalidator::class), new ScheduleStore())->register();

        // A prefetch is a hit on a stored file. See SpeculationRules.
        if ($config->speculationEagerness !== null) {
            new SpeculationRules($config->speculationEagerness)->register();
        }

        // Rank Math redirects in PHP, which a stored page skips. See RedirectionPurger.
        if (RankMath::isModuleActive('redirections')) {
            new RedirectionPurger($this->container->get(Invalidator::class))->register();
        }
    }

    /**
     * Purge deleted media from the nginx proxy cache, when a config file gives its zone.
     *
     * Like the page cache: the config file is the switch, and there is nothing to add to
     * `FoehnConfig::hooks`. The transforms are purged by `GlideTransformer::forget()`,
     * which receives the same `UploadsProxyCache` from the container.
     */
    private function registerProxyCachePurge(): void
    {
        $proxyCache = $this->container->get(UploadsProxyCache::class);

        if (!$proxyCache->enabled()) {
            return;
        }

        new DeletedMediaPurge($proxyCache)->register();
    }

    /**
     * Handle after_setup_theme hook.
     * Run early discoveries (theme setup, Timber init).
     */
    public function onAfterSetupTheme(): void
    {
        $runner = $this->container->get(DiscoveryRunner::class);
        $runner->runEarlyDiscoveries();
    }

    /**
     * Handle init hook.
     * Run main discoveries (post types, taxonomies, blocks).
     */
    public function onInit(): void
    {
        $runner = $this->container->get(DiscoveryRunner::class);
        $runner->runMainDiscoveries();

        $this->booted = true;
    }

    /**
     * Handle wp_loaded hook.
     * Run late discoveries (template controllers, REST routes).
     */
    public function onWpLoaded(): void
    {
        $runner = $this->container->get(DiscoveryRunner::class);
        $runner->runLateDiscoveries();
    }

    /**
     * Handle enqueue_block_editor_assets hook.
     * Ship the generic registrar and the discovered block definitions to the editor,
     * and the accessibility checks of the pre-publish panel.
     *
     * BlockEditorAssets and PrepublishChecks are resolved lazily: discoveries have not run at bootstrap time.
     */
    public function onEnqueueBlockEditorAssets(): void
    {
        $assets = $this->container->get(BlockEditorAssets::class);
        $assets->enqueue();

        $checks = $this->container->get(PrepublishChecks::class);
        $checks->enqueue();
    }
}
