<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\ConfigLoader;
use Studiometa\Foehn\Config\DiscoveryConfig;
use Studiometa\Foehn\Config\ErrorsConfig;
use Studiometa\Foehn\Config\FoehnConfig;
use Studiometa\Foehn\Config\RestConfig;
use Studiometa\Foehn\Config\TimberConfig;
use Studiometa\Foehn\Config\TraceConfig;
use Tempest\Discovery\DiscoveryCacheStrategy;
use Tempest\Discovery\DiscoveryLocation;

beforeEach(function () {
    wp_stub_reset();

    $this->container = bootTestContainer();
    $this->loader = new ConfigLoader($this->container);
    $this->location = new DiscoveryLocation('Tests\\Fixtures\\Config\\', dirname(__DIR__, 2) . '/Fixtures/Config');
});

afterEach(fn() => tearDownTestContainer());

describe('ConfigLoader', function () {
    it('registers what a config file returns', function () {
        $this->loader->load([$this->location]);

        expect($this->container->get(TimberConfig::class)->templatesDir)->toBe(['production-views']);
    });

    it('skips a file that returns something other than an object', function () {
        // nothing.config.php returns a string; registering it would make the next
        // `get()` for whatever it was meant to configure fail somewhere unrelated.
        expect(fn() => $this->loader->load([$this->location]))->not->toThrow(Throwable::class);
    });

    it('reads only the files named for the current environment', function () {
        $GLOBALS['wp_stub_environment_type'] = 'staging';

        $this->loader->load([$this->location]);

        expect($this->container->get(RestConfig::class)->defaultCapability)->toBe('manage_options');
        // The production file exists but does not apply, so the plain one stands.
        expect($this->container->get(TimberConfig::class)->templatesDir)->toBe(['app-views']);
    });

    it('lets the environment file win over the plain one', function () {
        $GLOBALS['wp_stub_environment_type'] = 'production';

        $this->loader->load([$this->location]);

        expect($this->container->get(TimberConfig::class)->templatesDir)->toBe(['production-views']);
    });

    it('changes only the config an environment file returns', function () {
        $this->container->config(new FoehnConfig(debug: true));
        $this->container->config(new DiscoveryConfig(cacheStrategy: DiscoveryCacheStrategy::FULL));
        $this->container->config(new ErrorsConfig());
        $this->container->config(new TraceConfig());

        $GLOBALS['wp_stub_environment_type'] = 'staging';

        $this->loader->load([$this->location]);

        // trace.staging.config.php changes the trace config…
        expect($this->container->get(TraceConfig::class)->traceRequests)->toBeTrue();
        // …and the configs of the other files and the defaults keep their values.
        expect($this->container->get(ErrorsConfig::class)->recordBrowserErrors)->toBeTrue();
        expect($this->container->get(ErrorsConfig::class)->recordErrors)->toBeNull();
        expect($this->container->get(FoehnConfig::class)->debug)->toBeTrue();
        expect($this->container->get(DiscoveryConfig::class)->cacheStrategy)->toBe(DiscoveryCacheStrategy::FULL);
    });

    it('leaves a config alone in an environment that has no file for it', function () {
        $this->container->config(new TraceConfig());

        $GLOBALS['wp_stub_environment_type'] = 'production';

        $this->loader->load([$this->location]);

        expect($this->container->get(TraceConfig::class)->traceRequests)->toBeNull();
    });

    it('lets the project override what a package ships', function () {
        $vendor = testVendorLocation('Vendor\\Package\\');

        file_put_contents(
            $vendor->path . '/timber.config.php',
            "<?php return new \\Studiometa\\Foehn\\Config\\TimberConfig(templatesDir: ['vendor-views']);",
        );

        try {
            $this->loader->load([$this->location, $vendor]);

            expect($this->container->get(TimberConfig::class)->templatesDir)->not->toBe(['vendor-views']);
        } finally {
            unlink($vendor->path . '/timber.config.php');
        }
    });

    it('lets the project override a package that Composer installed outside vendor', function () {
        $root = testComposerRoot(['acme/shipped' => ['symlink' => true]]);

        try {
            file_put_contents(
                $root . '/packages/acme/shipped/src/timber.config.php',
                "<?php return new \\Studiometa\\Foehn\\Config\\TimberConfig(templatesDir: ['package-views']);",
            );
            file_put_contents(
                $root . '/app/timber.config.php',
                "<?php return new \\Studiometa\\Foehn\\Config\\TimberConfig(templatesDir: ['app-views']);",
            );

            $discovered = new \Studiometa\Foehn\Discovery\DiscoveryLocations($root . '/app');
            $package = new DiscoveryLocation('Acme\\', (string) realpath($root . '/packages/acme/shipped/src'));
            $app = new DiscoveryLocation('App\\', (string) realpath($root . '/app'));

            // The package is outside vendor/: its path says nothing, Composer's installed data does.
            expect($package->isVendor())->toBeFalse();

            $loader = new ConfigLoader($this->container, new \Studiometa\Foehn\Discovery\InstalledPackages($discovered));
            $loader->load([$package, $app]);

            expect($this->container->get(TimberConfig::class)->templatesDir)->toBe(['app-views']);
            expect($loader->find([$package, $app]))->toBe([
                (string) realpath($root . '/packages/acme/shipped/src/timber.config.php'),
                (string) realpath($root . '/app/timber.config.php'),
            ]);
        } finally {
            removeTestComposerRoot($root);
        }
    });

    it('finds nothing in a directory that does not exist', function () {
        expect($this->loader->find([new DiscoveryLocation('App\\', testAppPath())]))->toBe([]);
    });
});
