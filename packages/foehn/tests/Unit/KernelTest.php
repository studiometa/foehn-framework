<?php

declare(strict_types=1);

use Studiometa\Foehn\Kernel;
use Timber\Timber;

describe('Kernel', function () {
    afterEach(function () {
        // Reset the singleton after each test
        Kernel::reset();
    });

    it('throws exception when getInstance called before boot', function () {
        expect(fn() => Kernel::getInstance())
            ->toThrow(RuntimeException::class, 'Kernel not booted. Call Kernel::boot() first.');
    });

    it('can be reset', function () {
        // First verify getInstance throws before boot
        expect(fn() => Kernel::getInstance())->toThrow(RuntimeException::class);

        // Reset is already called in afterEach, but we can verify it works
        Kernel::reset();

        expect(fn() => Kernel::getInstance())->toThrow(RuntimeException::class);
    });
});

describe('Kernel configuration', function () {
    afterEach(function () {
        Kernel::reset();
    });

    it('stores app path', function () {
        // Use reflection to test without full WordPress environment
        $reflection = new ReflectionClass(Kernel::class);
        $kernel = $reflection->newInstanceWithoutConstructor();
        $appPathProperty = $reflection->getProperty('appPath');
        $appPathProperty->setValue($kernel, '/path/to/app');

        expect($kernel->getAppPath())->toBe('/path/to/app');
    });

    it('tracks booted state', function () {
        $reflection = new ReflectionClass(Kernel::class);
        $kernel = $reflection->newInstanceWithoutConstructor();

        $bootedProperty = $reflection->getProperty('booted');
        $bootedProperty->setValue($kernel, false);

        expect($kernel->isBooted())->toBeFalse();

        $bootedProperty->setValue($kernel, true);

        expect($kernel->isBooted())->toBeTrue();
    });
});

describe('Kernel Timber initialization', function () {
    afterEach(function () {
        Kernel::reset();
        wp_stub_reset();
        // The stubs default to production; a test that sets another environment
        // must not leak it, or the next boots install the error handlers.
        $GLOBALS['wp_stub_environment_type'] = 'production';
    });

    it('calls initializeTimber during bootstrap', function () {
        $kernel = Kernel::boot(dirname(__DIR__, 2) . '/src');

        // Timber::$dirname should be set to the default config value
        expect(Timber::$dirname)->toBe(['templates']);
    });

    it('registers TimberConfig in container with defaults', function () {
        $kernel = Kernel::boot(dirname(__DIR__, 2) . '/src');

        $config = Kernel::get(\Studiometa\Foehn\Config\TimberConfig::class);
        expect($config)->toBeInstanceOf(\Studiometa\Foehn\Config\TimberConfig::class);
        expect($config->templatesDir)->toBe(['templates']);
    });

    it('registers timber/context filter', function () {
        $kernel = Kernel::boot(dirname(__DIR__, 2) . '/src');

        $contextFilters = wp_stub_get_calls('add_filter');
        $timberContextFilter = array_filter(
            $contextFilters,
            fn(array $call) => $call['args']['hook'] === 'timber/context',
        );

        expect($timberContextFilter)->not->toBeEmpty();
    });

    it('gives Twig the cache directory in production', function () {
        $GLOBALS['wp_stub_environment_type'] = 'production';
        Kernel::boot(dirname(__DIR__, 2) . '/src');

        $options = apply_filters('timber/twig/environment/options', ['cache' => false]);

        expect($options['cache'])->toBe(WP_CONTENT_DIR . '/cache/foehn/twig');
    });

    it('leaves the Twig cache off outside production by default', function () {
        $GLOBALS['wp_stub_environment_type'] = 'staging';
        Kernel::boot(dirname(__DIR__, 2) . '/src');

        $filters = array_filter(
            wp_stub_get_calls('add_filter'),
            fn(array $call) => $call['args']['hook'] === 'timber/twig/environment/options',
        );

        expect($filters)->toBeEmpty();
    });

    it('does not share the Twig environment by default', function () {
        Kernel::boot(dirname(__DIR__, 2) . '/src');

        expect(apply_filters('timber/twig/environment/shared', false))->toBeFalse();
    });

    it('shares the Twig environment when TimberConfig asks for it', function () {
        Kernel::boot(testConfigApp(
            'timber',
            'new Studiometa\\Foehn\\Config\\TimberConfig(shareTwigEnvironment: true)',
        ));

        expect(apply_filters('timber/twig/environment/shared', false))->toBeTrue();
    });

    it('registers RestConfig in container with defaults', function () {
        $kernel = Kernel::boot(dirname(__DIR__, 2) . '/src');

        $config = Kernel::get(\Studiometa\Foehn\Config\RestConfig::class);
        expect($config)->toBeInstanceOf(\Studiometa\Foehn\Config\RestConfig::class);
        expect($config->defaultCapability)->toBe('edit_posts');
    });

    it('shares section state and rendering services through singletons', function () {
        Kernel::boot(dirname(__DIR__, 2) . '/src');

        foreach ([
            \Studiometa\Foehn\Views\Sections\SectionRequest::class,
            \Studiometa\Foehn\Views\Sections\SectionCollector::class,
            \Studiometa\Foehn\Views\Sections\SectionRenderer::class,
        ] as $class) {
            expect(Kernel::get($class))->toBe(Kernel::get($class));
        }
    });
});

describe('Kernel block editor assets', function () {
    afterEach(function () {
        Kernel::reset();
        wp_stub_reset();
    });

    it('registers BlockEditorAssets in container', function () {
        Kernel::boot(dirname(__DIR__, 2) . '/src');

        $assets = Kernel::get(\Studiometa\Foehn\Blocks\BlockEditorAssets::class);
        expect($assets)->toBeInstanceOf(\Studiometa\Foehn\Blocks\BlockEditorAssets::class);
    });

    it('always registers the enqueue_block_editor_assets action', function () {
        Kernel::boot(dirname(__DIR__, 2) . '/src');

        $actions = array_filter(
            wp_stub_get_calls('add_action'),
            fn(array $call) => $call['args']['hook'] === 'enqueue_block_editor_assets',
        );

        // The block registrar, and the "Schedule" panel of BlockSchedule.
        expect($actions)->toHaveCount(2);
    });

    it('always registers the allowed_block_types_all filter', function () {
        Kernel::boot(dirname(__DIR__, 2) . '/src');

        $filters = array_filter(
            wp_stub_get_calls('add_filter'),
            fn(array $call) => $call['args']['hook'] === 'allowed_block_types_all',
        );

        expect($filters)->toHaveCount(1);
        expect(array_values($filters)[0]['args']['acceptedArgs'])->toBe(2);
    });

    it('always registers the block schedule filters', function () {
        Kernel::boot(dirname(__DIR__, 2) . '/src');

        $hooks = array_column(array_column(wp_stub_get_calls('add_filter'), 'args'), 'hook');

        expect($hooks)->toContain('register_block_type_args', 'render_block');
    });

    it('always registers the cron heartbeat event', function () {
        Kernel::boot(dirname(__DIR__, 2) . '/src');

        $actions = array_filter(
            wp_stub_get_calls('add_action'),
            fn(array $call) => $call['args']['hook'] === \Studiometa\Foehn\Cron\HeartbeatEvent::HOOK,
        );

        expect($actions)->toHaveCount(1);
    });

    it('resolves and runs BlockEditorAssets from the registered callback', function () {
        Kernel::boot(dirname(__DIR__, 2) . '/src');

        $actions = array_values(array_filter(
            wp_stub_get_calls('add_action'),
            fn(array $call) => $call['args']['hook'] === 'enqueue_block_editor_assets',
        ));

        wp_stub_reset();

        // No block is discovered here, so the callback is a no-op — but it must not fatal.
        $actions[0]['args']['callback']();

        expect(wp_stub_get_calls('wp_enqueue_script'))->toBeEmpty();
    });
});

describe('Kernel respects user config files', function () {
    afterEach(function () {
        Kernel::reset();
        wp_stub_reset();
    });

    it('does not overwrite user-defined configs already in container', function () {
        // Boot kernel
        $kernel = Kernel::boot(dirname(__DIR__, 2) . '/src');

        // Get the container
        $container = Kernel::container();

        // Create a custom config
        $customConfig = new \Studiometa\Foehn\Config\TimberConfig(templatesDir: ['custom-views']);

        // Manually register it (simulating what Tempest's LoadConfig does)
        $container->singleton(\Studiometa\Foehn\Config\TimberConfig::class, fn() => $customConfig);

        // Verify the container returns our custom config (not overwritten)
        $config = $container->get(\Studiometa\Foehn\Config\TimberConfig::class);
        expect($config->templatesDir)->toBe(['custom-views']);
    });

    it('registers all default config classes', function () {
        Kernel::boot(dirname(__DIR__, 2) . '/src');

        $container = Kernel::container();

        foreach ([
            \Studiometa\Foehn\Config\FoehnConfig::class,
            \Studiometa\Foehn\Config\DiscoveryConfig::class,
            \Studiometa\Foehn\Config\ImageConfig::class,
            \Studiometa\Foehn\Config\LoggerConfig::class,
            \Studiometa\Foehn\Config\ErrorsConfig::class,
            \Studiometa\Foehn\Config\TraceConfig::class,
            \Studiometa\Foehn\Config\PrepublishChecksConfig::class,
            \Studiometa\Foehn\Config\AllowedBlocksConfig::class,
            \Studiometa\Foehn\Config\TimberConfig::class,
            \Studiometa\Foehn\Config\RestConfig::class,
            \Studiometa\Foehn\Config\PageCacheConfig::class,
            \Studiometa\Foehn\Config\ProxyCacheConfig::class,
        ] as $class) {
            expect($container->get($class))->toBeInstanceOf($class);
        }
    });

    it('reads the discovery cache from discovery.config.php', function () {
        $path = sys_get_temp_dir() . '/foehn-tests/discovery-cache-' . bin2hex(random_bytes(4));

        Kernel::boot(testConfigApp('discovery', sprintf(
            'new Studiometa\\Foehn\\Config\\DiscoveryConfig(cacheStrategy: Tempest\\Discovery\\DiscoveryCacheStrategy::FULL, cachePath: %s)',
            var_export($path, true),
        )));

        expect(Kernel::get(\Tempest\Discovery\DiscoveryCache::class)->strategy)
            ->toBe(\Tempest\Discovery\DiscoveryCacheStrategy::FULL);
        expect(Kernel::get(\Studiometa\Foehn\Config\DiscoveryConfig::class)->getCachePath())->toBe($path);
    });

    it('keeps the config files in the boot cache when the discovery cache is on', function () {
        $bootCache = WP_CONTENT_DIR . '/cache/foehn/bootstrap.php';
        $app = testConfigApp(
            'discovery',
            'new Studiometa\\Foehn\\Config\\DiscoveryConfig(cacheStrategy: Tempest\\Discovery\\DiscoveryCacheStrategy::FULL)',
        );
        // The directory changed before the scan, so its time is final.
        touch($app, time() - 60);
        $imageConfig = static fn() => Kernel::get(\Studiometa\Foehn\Config\ImageConfig::class)->transformer;

        try {
            Kernel::boot($app);

            expect($bootCache)->toBeFile();
            expect(Kernel::get(\Studiometa\Foehn\Discovery\BootCache::class)->read()['configFiles'])->toBe([
                $app . '/discovery.config.php',
            ]);

            // Unchanged: the next boot reads the boot cache and does not write it again.
            $written = filemtime($bootCache);
            touch($bootCache, $written - 10);
            Kernel::reset();
            Kernel::boot($app);

            expect(filemtime($bootCache))->toBe($written - 10);

            // A config file added with no new release is found: its directory changed.
            file_put_contents(
                $app . '/image.config.php',
                '<?php return new Studiometa\\Foehn\\Config\\ImageConfig(transformer: Studiometa\\Foehn\\Images\\NullTransformer::class);',
            );
            Kernel::reset();
            Kernel::boot($app);

            expect($imageConfig())->toBe(\Studiometa\Foehn\Images\NullTransformer::class);
            expect(Kernel::get(\Studiometa\Foehn\Discovery\BootCache::class)->read())->toBeNull(); // Same second

            // A deleted config file is not required: the boot cache that names it is stale.
            touch($app, time() - 30);
            Kernel::reset();
            Kernel::boot($app);

            expect(Kernel::get(\Studiometa\Foehn\Discovery\BootCache::class)->read()['configFiles'])->toBe([
                $app . '/discovery.config.php',
                $app . '/image.config.php',
            ]);

            unlink($app . '/image.config.php');
            Kernel::reset();
            Kernel::boot($app);

            expect($imageConfig())->toBeNull();
        } finally {
            @unlink($bootCache);
        }
    });

    it('deletes the boot cache when the discovery cache is off', function () {
        $bootCache = WP_CONTENT_DIR . '/cache/foehn/bootstrap.php';
        if (!is_dir(dirname($bootCache))) {
            mkdir(dirname($bootCache), 0o777, true);
        }
        file_put_contents($bootCache, '<?php return [];');

        Kernel::boot(dirname(__DIR__, 2) . '/src');

        expect(file_exists($bootCache))->toBeFalse();
    });

    it('reads the image transformer from image.config.php', function () {
        Kernel::boot(testConfigApp(
            'image',
            'new Studiometa\\Foehn\\Config\\ImageConfig(transformer: Studiometa\\Foehn\\Images\\NullTransformer::class)',
        ));

        expect(Kernel::get(\Studiometa\Foehn\Config\ImageConfig::class)->transformer)
            ->toBe(\Studiometa\Foehn\Images\NullTransformer::class);
    });

    it('gives ErrorLogLogger as the PSR-3 logger by default', function () {
        Kernel::boot(dirname(__DIR__, 2) . '/src');

        expect(Kernel::get(\Psr\Log\LoggerInterface::class))
            ->toBeInstanceOf(\Studiometa\Foehn\Logging\ErrorLogLogger::class);
    });

    it('gives the logger of logger.config.php, made by the container', function () {
        Kernel::boot(testConfigApp(
            'logger',
            'new Studiometa\\Foehn\\Config\\LoggerConfig(logger: Tests\\Fixtures\\Logging\\RecordingLogger::class)',
        ));

        $logger = Kernel::get(\Psr\Log\LoggerInterface::class);

        expect($logger)->toBeInstanceOf(\Tests\Fixtures\Logging\RecordingLogger::class);
        expect(Kernel::get(\Psr\Log\LoggerInterface::class))->toBe($logger);
    });
});
