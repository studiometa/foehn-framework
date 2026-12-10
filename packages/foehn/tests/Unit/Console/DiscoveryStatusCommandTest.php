<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\DiscoveryConfig;
use Studiometa\Foehn\Console\Commands\DiscoveryStatusCommand;
use Studiometa\Foehn\Console\WpCli;
use Studiometa\Foehn\Discovery\DiscoveryFingerprint;
use Studiometa\Foehn\Discovery\DiscoveryLocations;
use Studiometa\Foehn\Discovery\DiscoveryRunner;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Tempest\Discovery\DiscoveryCache;
use Tempest\Discovery\DiscoveryCacheStrategy;
use Tests\Fixtures\ProblemApp\Gallery;

/**
 * Everything the command wrote, as one string.
 */
function statusOutput(): string
{
    return implode("\n", [
        ...array_column(array_column(wp_stub_get_calls('wp_cli_log'), 'args'), 'message'),
        ...array_column(array_column(wp_stub_get_calls('wp_cli_line'), 'args'), 'message'),
    ]);
}

beforeEach(function () {
    wp_stub_reset();

    $this->pool = new ArrayAdapter();
    $this->locations = new DiscoveryLocations(testFixturePath('App'));

    $this->status = fn(
        DiscoveryCacheStrategy $strategy,
        string $app = 'App',
    ): DiscoveryStatusCommand => new DiscoveryStatusCommand(
        new WpCli(),
        $this->pool,
        $this->locations,
        new DiscoveryConfig(cacheStrategy: $strategy),
        testDiscoveryRunner(bootTestContainer(), testFixturePath($app)),
        new DiscoveryFingerprint($this->locations),
    );
});

afterEach(fn() => tearDownTestContainer());

describe('discovery:status', function () {
    it('reports no problems when every class registers', function () {
        ($this->status)(DiscoveryCacheStrategy::FULL)([], []);

        expect(statusOutput())->toContain('Problems: 0');
    });

    it('lists each class discovery skipped, with the reason and the fix', function () {
        ($this->status)(DiscoveryCacheStrategy::FULL, 'ProblemApp')([], []);

        $output = statusOutput();

        expect($output)->toContain('Problems: 1');
        expect($output)->toContain(
            '  '
            . Gallery::class
            . ' has #[AsPostType] but does not extend Timber\\Post, so the post type is not registered.'
            . ' Fix: Declare '
            . Gallery::class
            . ' with `extends \\Timber\\Post`.',
        );
    });

    it('reports the strategy and the cache path', function () {
        ($this->status)(DiscoveryCacheStrategy::FULL)([], []);

        $output = statusOutput();

        expect($output)->toContain('Strategy: full');
        expect($output)->toContain('Enabled: Yes');
        expect($output)->toContain('Cache path:');
    });

    it('names every location, and marks a cold one', function () {
        ($this->status)(DiscoveryCacheStrategy::FULL)([], []);

        $output = statusOutput();

        foreach ($this->locations->all() as $location) {
            expect($output)->toContain($this->locations->label($location));
        }

        expect($output)->toContain('Locations cached: 0/' . count($this->locations->all()));
    });

    it('tells two locations sharing a namespace apart', function () {
        // The ACF package maps the same PSR-4 prefix as the framework, so the
        // namespace alone names both of them.
        ($this->status)(DiscoveryCacheStrategy::FULL)([], []);

        expect(statusOutput())->toContain('Studiometa\\Foehn\\ (');
    });

    it('warns while the cache is incomplete', function () {
        ($this->status)(DiscoveryCacheStrategy::FULL)([], []);

        expect(wp_stub_get_calls('wp_cli_warning'))->toHaveCount(1);
        expect(wp_stub_get_calls('wp_cli_success'))->toBeEmpty();
    });

    it('reports a warm cache as valid', function () {
        foreach ($this->locations->all() as $location) {
            $this->pool->save($this->pool->getItem($location->key)->set([]));
        }

        new DiscoveryFingerprint($this->locations)->save($this->pool);

        ($this->status)(DiscoveryCacheStrategy::FULL)([], []);

        expect(wp_stub_get_calls('wp_cli_success'))->toHaveCount(1);
        expect(statusOutput())->toContain(sprintf('Locations cached: %1$d/%1$d', count($this->locations->all())));
    });

    it('reports the fingerprint and the fingerprint the cache was written for', function () {
        $fingerprint = new DiscoveryFingerprint($this->locations);

        ($this->status)(DiscoveryCacheStrategy::FULL)([], []);

        $output = statusOutput();

        expect($output)->toContain('Fingerprint: ' . $fingerprint->value());
        expect($output)->toContain('  composerLock: ');
        expect($output)->toContain('  release: ');
        expect($output)->toContain('  project: ');
        expect($output)->toContain('Cache written for: (none)');

        wp_stub_reset();
        $fingerprint->save($this->pool);
        ($this->status)(DiscoveryCacheStrategy::FULL)([], []);

        expect(statusOutput())->toContain('Cache written for: this fingerprint');
    });

    it('warns when the cache was written for other code', function () {
        foreach ($this->locations->all() as $location) {
            $this->pool->save($this->pool->getItem($location->key)->set([]));
        }

        $this->pool->save($this->pool->getItem(DiscoveryFingerprint::KEY)->set('an-earlier-release'));

        ($this->status)(DiscoveryCacheStrategy::FULL)([], []);

        expect(statusOutput())->toContain('Cache written for: an-earlier-release');
        expect(wp_stub_get_calls('wp_cli_warning'))->toHaveCount(1);
        expect(wp_stub_get_calls('wp_cli_success'))->toBeEmpty();
    });

    it('warns about other code before the problems check scans again', function () {
        // The problems check runs discovery. With the pool of the runner, that
        // clears an outdated cache and stores the current fingerprint, so the
        // command must read the fingerprint first.
        foreach ($this->locations->all() as $location) {
            $this->pool->save($this->pool->getItem($location->key)->set([]));
        }

        $this->pool->save($this->pool->getItem(DiscoveryFingerprint::KEY)->set('an-earlier-release'));

        $runner = new DiscoveryRunner(
            bootTestContainer(),
            new DiscoveryCache(DiscoveryCacheStrategy::FULL, $this->pool),
            $this->pool,
            $this->locations,
        );

        new DiscoveryStatusCommand(
            new WpCli(),
            $this->pool,
            $this->locations,
            new DiscoveryConfig(cacheStrategy: DiscoveryCacheStrategy::FULL),
            $runner,
            new DiscoveryFingerprint($this->locations),
        )([], []);

        expect(statusOutput())->toContain('Cache written for: an-earlier-release');
        expect(wp_stub_get_calls('wp_cli_warning'))->toHaveCount(1);
        expect(wp_stub_get_calls('wp_cli_success'))->toBeEmpty();
    });

    it('says caching is off rather than warning about it', function () {
        ($this->status)(DiscoveryCacheStrategy::NONE)([], []);

        expect(statusOutput())->toContain('Discovery cache is disabled');
        expect(wp_stub_get_calls('wp_cli_warning'))->toBeEmpty();
        expect(wp_stub_get_calls('wp_cli_success'))->toBeEmpty();
    });
});
