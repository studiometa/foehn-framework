<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Client;
use Studiometa\Foehn\Smoke\Support\Site;

/**
 * `app/discovery.config.php`, against a real WordPress in the `local` environment.
 *
 * The unit suite proves that the kernel reads DiscoveryConfig. What only a real site can
 * show is that the file of the starter turns the cache on, that a file of one environment
 * turns it off without a copy of the other configs, and that a page renders from a cold
 * scan and from a restored cache.
 */

/** A file the suite writes and removes: the discovery cache off in `local`. */
const DISCOVERY_LOCAL_CONFIG = 'theme/app/discovery.local.config.php';

/**
 * The strategy and the cached locations that `wp foehn discovery:status` prints.
 *
 * @return array{strategy: string, cached: int, total: int}
 */
function discoveryStatus(): array
{
    $output = Site::run('wp foehn discovery:status')['output'];

    preg_match('/Strategy: (\w+)/', $output, $strategy);
    preg_match('/Locations cached: (\d+)\/(\d+)/', $output, $counts);

    return [
        'strategy' => $strategy[1] ?? '',
        'cached' => (int) ($counts[1] ?? 0),
        'total' => (int) ($counts[2] ?? 0),
    ];
}

function removeDiscoveryLocalConfig(): void
{
    $path = Site::path(DISCOVERY_LOCAL_CONFIG);

    if (is_file($path)) {
        unlink($path);
    }
}

beforeEach(function () {
    Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.');
});

afterAll(function () {
    if (!Site::isRunning()) {
        return;
    }

    removeDiscoveryLocalConfig();
    Site::wp('wp foehn discovery:clear');
});

it('caches discovery with the discovery.config.php of the starter, cold and restored', function () {
    removeDiscoveryLocalConfig();
    Site::wp('wp foehn discovery:clear');

    // Cold: the request scans every location, and stores what it found.
    expect(Client::get((string) Site::url() . '/')->status)->toBe(200);

    $status = discoveryStatus();

    expect($status['strategy'])->toBe('full');
    expect($status['total'])->toBeGreaterThan(0);
    expect($status['cached'])->toBe($status['total']);

    // Restored: the next request reads the cache.
    expect(Client::get((string) Site::url() . '/')->status)->toBe(200);
});

it('keeps the locations and the config files in a boot cache while the discovery cache is on', function () {
    $bootCache = Site::path('web/wp-content/cache/foehn/bootstrap.php');

    removeDiscoveryLocalConfig();

    // The result of the command, not the absence of the file: a WP-Cron loopback that
    // the last request of the previous test started can boot Føhn and write the boot
    // cache again at any moment after the clear.
    expect(Site::run('wp foehn discovery:clear')['output'])->toContain('Discovery cache cleared.');

    // The first request finds the locations and the config files, and stores them.
    expect(Client::get((string) Site::url() . '/')->status)->toBe(200);
    expect(is_file($bootCache))->toBeTrue();
    expect(file_get_contents($bootCache))->toContain('discovery.config.php');

    // The next request boots from it.
    expect(Client::get((string) Site::url() . '/')->status)->toBe(200);
    expect(discoveryStatus()['strategy'])->toBe('full');

    expect(Site::run('wp foehn discovery:clear')['output'])->toContain('Discovery cache cleared.');
});

it('turns the discovery cache off with an environment file of DiscoveryConfig only', function () {
    file_put_contents(Site::path(DISCOVERY_LOCAL_CONFIG), <<<'PHP'
        <?php

        declare(strict_types=1);

        // Written by the smoke suite, removed when it finishes.
        return new Studiometa\Foehn\Config\DiscoveryConfig(
            cacheStrategy: Tempest\Discovery\DiscoveryCacheStrategy::NONE,
        );
        PHP);
    // Opcache ignores a file younger than two seconds.
    sleep(3);
    Site::wp('wp foehn discovery:clear');

    expect(Client::get((string) Site::url() . '/')->status)->toBe(200);

    $status = discoveryStatus();

    expect($status['strategy'])->toBe('none');
    expect($status['cached'])->toBe(0);
    expect(is_file(Site::path('web/wp-content/cache/foehn/bootstrap.php')))->toBeFalse();

    // The hooks of foehn.config.php still apply: the file changed the discovery cache only.
    expect(Site::wp('wp eval "echo has_filter(\'xmlrpc_enabled\') === false ? \'no\' : \'yes\';"'))->toBe('yes');
});
