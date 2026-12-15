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

/**
 * Set the modification time of a directory and of each directory under it.
 */
function backdateDirectories(string $path, int $time): void
{
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST,
    );

    foreach ($iterator as $file) {
        if ($file->isDir()) {
            touch($file->getPathname(), $time);
        }
    }

    touch($path, $time);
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
        mkdir($this->project . '/app/Config');
        file_put_contents($this->project . '/app/foehn.config.php', '<?php return null;');
        file_put_contents($this->project . '/app/Config/discovery.config.php', '<?php return null;');
        $this->configFiles = [
            $this->project . '/app/foehn.config.php',
            $this->project . '/app/Config/discovery.config.php',
        ];

        // The directories changed before the scan: a time in the scan's second is not trusted.
        $this->past = time() - 60;
        backdateDirectories($this->project, $this->past);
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

    it('ignores a file that names a config file that was deleted', function () {
        bootCacheAt($this->directory)->write($this->locations, $this->configFiles);
        unlink($this->project . '/app/Config/discovery.config.php');

        expect(bootCacheAt($this->directory)->read())->toBeNull();
    });

    it('ignores a file when a config file was deleted and its directory has its earlier time', function () {
        // A copy that keeps the times, such as `rsync -t`, can give the earlier time back.
        bootCacheAt($this->directory)->write($this->locations, $this->configFiles);
        unlink($this->project . '/app/Config/discovery.config.php');
        touch($this->project . '/app/Config', $this->past);

        expect(bootCacheAt($this->directory)->read())->toBeNull();
    });

    it('ignores a file when a config file was added to a directory of the project', function (string $path) {
        bootCacheAt($this->directory)->write($this->locations, $this->configFiles);

        expect(bootCacheAt($this->directory)->read())->not->toBeNull();

        if (!is_dir(dirname($this->project . '/app/' . $path))) {
            mkdir(dirname($this->project . '/app/' . $path));
        }

        file_put_contents($this->project . '/app/' . $path, '<?php return null;');

        expect(bootCacheAt($this->directory)->read())->toBeNull();
    })->with([
        'at the top' => ['page-cache.local.config.php'],
        'in a directory' => ['Config/image.config.php'],
        'in a new directory' => ['Settings/timber.config.php'],
    ]);

    it('keeps using a file when the directories of the project did not change', function () {
        bootCacheAt($this->directory)->write($this->locations, $this->configFiles);

        // A config file whose contents change is read again by each request anyway.
        file_put_contents($this->project . '/app/foehn.config.php', '<?php return 1;');

        expect(bootCacheAt($this->directory)->read()['configFiles'])->toBe($this->configFiles);
    });

    it('does not compare the directories of packages', function () {
        bootCacheAt($this->directory)->write($this->locations, $this->configFiles);
        file_put_contents($this->project . '/vendor/package/src/package.config.php', '<?php return null;');

        // Packages follow composer.lock, which is in the fingerprint.
        expect(bootCacheAt($this->directory)->read())->not->toBeNull();
    });

    it('ignores a file when a directory changed in the second of the scan or later', function () {
        touch($this->project . '/app', $this->past + 10);

        bootCacheAt($this->directory)->write($this->locations, $this->configFiles, scannedAt: $this->past + 10);

        // In the same second, a file can be added with no new time for the directory.
        expect(bootCacheAt($this->directory)->read())->toBeNull();

        // Scanned in a later second, the time is final.
        bootCacheAt($this->directory)->write($this->locations, $this->configFiles, scannedAt: $this->past + 11);

        expect(bootCacheAt($this->directory)->read())->not->toBeNull();
    });

    it('leaves its own directory out when it is in a location of the project', function () {
        mkdir($this->project . '/app/cache');
        backdateDirectories($this->project, $this->past);

        $cache = bootCacheAt($this->project . '/app/cache');
        $cache->write($this->locations, $this->configFiles);

        // Writing the file changed the time of its directory.
        expect($cache->read())->not->toBeNull();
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
