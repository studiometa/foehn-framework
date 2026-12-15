<?php

declare(strict_types=1);

use Studiometa\Foehn\Discovery\BootCache;
use Studiometa\Foehn\Discovery\DiscoveryFingerprint;
use Studiometa\Foehn\Discovery\DiscoveryLocations;
use Tempest\Discovery\DiscoveryLocation;

/**
 * A boot cache in a temporary directory, for the given app path and release.
 */
function bootCacheAt(string $directory, string $appPath = '/srv/app', ?string $release = null): BootCache
{
    putenv($release === null ? 'OTEL_RESOURCE_ATTRIBUTES' : 'OTEL_RESOURCE_ATTRIBUTES=service.version=' . $release);

    return new BootCache(
        $directory . '/bootstrap.php',
        $appPath,
        new DiscoveryFingerprint(new DiscoveryLocations($appPath)),
    );
}

describe('BootCache', function () {
    beforeEach(function () {
        wp_stub_reset();
        $this->directory = sys_get_temp_dir() . '/foehn-tests/boot-cache-' . bin2hex(random_bytes(4));

        // Tempest resolves the path of each location, so the directories exist.
        $this->project = sys_get_temp_dir() . '/foehn-tests/boot-cache-project-' . bin2hex(random_bytes(4));
        mkdir($this->project . '/app', 0o777, true);
        mkdir($this->project . '/vendor/package/src', 0o777, true);
        $this->project = realpath($this->project);

        $this->locations = [
            new DiscoveryLocation('App\\', $this->project . '/app'),
            new DiscoveryLocation('Vendor\\Package\\', $this->project . '/vendor/package/src', [
                $this->project . '/vendor/package/src/Skip',
            ]),
        ];
        $this->configFiles = ['/srv/app/foehn.config.php', '/srv/app/discovery.config.php'];
    });

    afterEach(function () {
        putenv('OTEL_RESOURCE_ATTRIBUTES');
        wp_stub_reset();
        // wp_stub_reset() leaves the environment as it is.
        $GLOBALS['wp_stub_environment_type'] = 'production';
    });

    it('gives back the locations and the config files it stored', function () {
        $cache = bootCacheAt($this->directory);

        expect($cache->write($this->locations, $this->configFiles))->toBeTrue();

        $read = bootCacheAt($this->directory)->read();

        expect($read['configFiles'])->toBe($this->configFiles);
        expect(array_map(static fn(DiscoveryLocation $location): array => [
            $location->namespace,
            $location->path,
            $location->ignore,
        ], $read['locations']))->toBe([
            ['App\\', $this->project . '/app', []],
            [
                'Vendor\\Package\\',
                $this->project . '/vendor/package/src',
                [$this->project . '/vendor/package/src/Skip'],
            ],
        ]);
    });

    it('ignores a file that names a directory that is gone', function () {
        bootCacheAt($this->directory)->write($this->locations, $this->configFiles);
        rmdir($this->project . '/vendor/package/src');

        expect(bootCacheAt($this->directory)->read())->toBeNull();
    });

    it('gives nothing when there is no file', function () {
        expect(bootCacheAt($this->directory)->read())->toBeNull();
    });

    it('ignores a file written for another release', function () {
        bootCacheAt($this->directory, release: '1.0.0')->write($this->locations, $this->configFiles);

        expect(bootCacheAt($this->directory, release: '1.0.0')->read())->not->toBeNull();
        expect(bootCacheAt($this->directory, release: '1.1.0')->read())->toBeNull();
    });

    it('ignores a file written for another environment', function () {
        $GLOBALS['wp_stub_environment_type'] = 'production';
        bootCacheAt($this->directory)->write($this->locations, $this->configFiles);

        $GLOBALS['wp_stub_environment_type'] = 'staging';

        expect(bootCacheAt($this->directory)->read())->toBeNull();
    });

    it('ignores a file written for another app directory', function () {
        bootCacheAt($this->directory, appPath: '/srv/app')->write($this->locations, $this->configFiles);

        expect(bootCacheAt($this->directory, appPath: '/srv/other')->read())->toBeNull();
    });

    it('ignores a file that is not one it wrote', function (string $contents) {
        mkdir($this->directory, 0o777, true);
        file_put_contents($this->directory . '/bootstrap.php', $contents);

        expect(bootCacheAt($this->directory)->read())->toBeNull();
    })->with([
        'a file that throws' => ['<?php throw new RuntimeException("broken");'],
        'not an array' => ['<?php return "nothing";'],
        'no key' => ["<?php return ['locations' => [], 'configFiles' => []];"],
    ]);

    it('deletes its file', function () {
        $cache = bootCacheAt($this->directory);
        $cache->write($this->locations, $this->configFiles);

        expect($cache->exists())->toBeTrue();
        expect($cache->clear())->toBeTrue();
        expect($cache->exists())->toBeFalse();
        expect($cache->clear())->toBeTrue();
    });

    it('answers false when the directory cannot be written', function () {
        mkdir($this->directory, 0o777, true);
        file_put_contents($this->directory . '/file', '');

        // A file where the directory should be: mkdir() fails as on a read-only disk.
        $cache = bootCacheAt($this->directory . '/file');

        expect($cache->write($this->locations, $this->configFiles))->toBeFalse();
        expect($cache->read())->toBeNull();
    });

    it('lives in wp-content/cache/foehn', function () {
        $cache = BootCache::inContentDirectory(
            '/srv/app',
            new DiscoveryFingerprint(new DiscoveryLocations('/srv/app')),
        );

        expect($cache->path())->toBe(WP_CONTENT_DIR . '/cache/foehn/bootstrap.php');
    });
});
