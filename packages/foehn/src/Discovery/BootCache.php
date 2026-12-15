<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Discovery;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Studiometa\Foehn\Helpers\Quietly;
use Tempest\Discovery\DiscoveryLocation;
use Throwable;

/**
 * The values the kernel reads before discovery, kept in a PHP file.
 *
 * Before discovery restores its cache, each request needs the discovery locations,
 * which {@see DiscoveryLocations} reads from Composer's `installed.json`, and the
 * config files, which {@see \Studiometa\Foehn\Config\ConfigLoader} finds by walking
 * each location. Both change only when the code changes, and together they cost
 * about 3 ms per request. This file keeps them as a `var_export()`'d array, which
 * OPcache loads at almost no cost.
 *
 * The path is fixed, because the file is read before the config files:
 * `DiscoveryConfig::$cachePath` is not known yet.
 *
 * The file keeps a key: the discovery fingerprint, the WordPress environment and the
 * app directory. A file with another key is ignored, as is a file of an earlier
 * format. The kernel writes the file only when the discovery cache is on, and
 * deletes it when the cache is off.
 *
 * The fingerprint does not change when a config file is added to or deleted from the
 * project with no new release. So the file also keeps the modification time of each
 * directory of the project's own locations: adding, deleting or renaming a file
 * changes the time of its directory. A request compares these times, which costs one
 * `stat()` for each directory and no directory listing, and checks that each config
 * file is still a file. The locations of packages follow `composer.lock`, which is in
 * the fingerprint, so their directories are not compared.
 *
 * A time has a precision of one second. A directory that changed in the second the
 * scan started, or later, can change again with no new time, so a file with such a
 * time is not used: the next request scans again and writes the file again.
 */
final class BootCache
{
    /** Bump when the shape of the stored array changes. */
    private const int VERSION = 2;

    public function __construct(
        private readonly string $path,
        private readonly string $appPath,
        private readonly DiscoveryFingerprint $fingerprint,
    ) {}

    /**
     * The boot cache of a project, in `wp-content/cache/foehn/`.
     */
    public static function inContentDirectory(string $appPath, DiscoveryFingerprint $fingerprint): self
    {
        $directory = defined('WP_CONTENT_DIR')
            ? (string) constant('WP_CONTENT_DIR') . '/cache/foehn'
            : sys_get_temp_dir() . '/foehn'; // Outside WordPress (tests)

        return new self($directory . '/bootstrap.php', $appPath, $fingerprint);
    }

    public function path(): string
    {
        return $this->path;
    }

    /**
     * The stored values, or null when there is no file, it was written for other code,
     * or the config files of the project changed since.
     *
     * @return array{locations: list<DiscoveryLocation>, configFiles: list<string>}|null
     */
    public function read(): ?array
    {
        if (!is_file($this->path)) {
            return null;
        }

        try {
            $data = include $this->path;
        } catch (Throwable) {
            return null;
        }

        if (
            !is_array($data)
            || ($data['key'] ?? null) !== $this->key()
            || !is_array($data['locations'] ?? null)
            || !is_array($data['configFiles'] ?? null)
            || !is_array($data['directories'] ?? null)
            || !is_int($data['scannedAt'] ?? null)
        ) {
            return null;
        }

        // The stat cache of PHP lasts for the process, which can be longer than a request.
        clearstatcache();

        if (!$this->directoriesAreUnchanged($data['directories'], $data['scannedAt'])) {
            return null;
        }

        $configFiles = array_values(array_filter($data['configFiles'], is_string(...)));

        // A deleted config file would end the request in a fatal error at its `require`.
        if (!array_all($configFiles, static fn(string $path): bool => is_file($path))) {
            return null;
        }

        $locations = [];

        foreach ($data['locations'] as $location) {
            $location = $this->restoreLocation($location);

            if ($location === null) {
                return null;
            }

            $locations[] = $location;
        }

        return ['locations' => $locations, 'configFiles' => $configFiles];
    }

    /**
     * Store the values for the code that runs now.
     *
     * A directory that cannot be written answers false and does not throw: the kernel
     * then finds the values again on each request, as it does without the file.
     *
     * `$scannedAt` is the time the config files were looked for, taken before the scan.
     * A directory that changed during the scan then has a time that is not earlier, and
     * the file is not used.
     *
     * @param list<DiscoveryLocation> $locations
     * @param list<string> $configFiles
     */
    public function write(array $locations, array $configFiles, ?int $scannedAt = null): bool
    {
        $data = [
            'key' => $this->key(),
            'scannedAt' => $scannedAt ?? time(),
            'directories' => $this->directoryTimes($locations),
            'locations' => array_map(static fn(DiscoveryLocation $location): array => [
                'namespace' => $location->namespace,
                'path' => $location->path,
                'ignore' => $location->ignore,
            ], $locations),
            'configFiles' => $configFiles,
        ];

        $written = Quietly::run(fn(): bool => $this->writeFile(
            '<?php return ' . var_export($data, true) . ';' . PHP_EOL,
        ));

        if ($written) {
            $this->invalidateOpcache();
        }

        return $written;
    }

    /**
     * Delete the file. True when there is no file afterwards.
     */
    public function clear(): bool
    {
        if (!is_file($this->path)) {
            return true;
        }

        $deleted = Quietly::run(fn(): bool => unlink($this->path));
        $this->invalidateOpcache();

        return $deleted;
    }

    /**
     * Whether a file exists, whatever code it was written for.
     */
    public function exists(): bool
    {
        return is_file($this->path);
    }

    /**
     * Whether each directory has the time that was stored, and that time is earlier
     * than the scan.
     *
     * @param array<mixed> $directories
     */
    private function directoriesAreUnchanged(array $directories, int $scannedAt): bool
    {
        foreach ($directories as $directory => $time) {
            if (
                !is_string($directory)
                || !is_int($time)
                || $time >= $scannedAt
                || !is_dir($directory)
                || filemtime($directory) !== $time
            ) {
                return false;
            }
        }

        return true;
    }

    /**
     * The modification time of each directory of the project's own locations.
     *
     * The same directories that {@see \Studiometa\Foehn\Config\ConfigLoader} walks for
     * config files. A directory that a symbolic link names is kept, but not walked, as
     * the loader does not walk it. The directory of this file is left out: writing the
     * file changes its time.
     *
     * @param list<DiscoveryLocation> $locations
     * @return array<string, int>
     */
    private function directoryTimes(array $locations): array
    {
        $own = dirname($this->path);
        $times = [];

        foreach ($locations as $location) {
            if ($location->isVendor() || !is_dir($location->path)) {
                continue;
            }

            $directories = [$location->path];
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($location->path, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST,
            );

            /** @var SplFileInfo $file */
            foreach ($iterator as $file) {
                if (!$file->isDir()) {
                    continue;
                }

                $directories[] = $file->getPathname();
            }

            foreach ($directories as $directory) {
                if ($directory === $own || str_starts_with($directory, $own . '/')) {
                    continue;
                }

                $time = filemtime($directory);

                if ($time !== false) {
                    $times[$directory] = $time;
                }
            }
        }

        return $times;
    }

    private function restoreLocation(mixed $location): ?DiscoveryLocation
    {
        if (
            !is_array($location)
            || !is_string($location['namespace'] ?? null)
            || !is_string($location['path'] ?? null)
            || !is_array($location['ignore'] ?? null)
        ) {
            return null;
        }

        try {
            return new DiscoveryLocation($location['namespace'], $location['path'], $location['ignore']);
        } catch (Throwable) {
            // A location whose directory is gone: Tempest resolves each path.
            return null;
        }
    }

    private function writeFile(string $contents): bool
    {
        $directory = dirname($this->path);

        if (!is_dir($directory) && !mkdir($directory, 0o775, true) && !is_dir($directory)) {
            return false;
        }

        // Written next to the file and renamed, so a request never includes half a file.
        $temporary = $this->path . '.' . bin2hex(random_bytes(4)) . '.tmp';

        if (file_put_contents($temporary, $contents) === false) {
            return false;
        }

        if (!rename($temporary, $this->path)) {
            unlink($temporary);

            return false;
        }

        return true;
    }

    /**
     * The code the file is written for.
     */
    private function key(): string
    {
        $environment = function_exists('wp_get_environment_type') ? wp_get_environment_type() : 'production';

        return hash('xxh128', serialize([self::VERSION, $this->fingerprint->value(), $environment, $this->appPath]));
    }

    /**
     * With `opcache.validate_timestamps` off, OPcache would keep the earlier file.
     */
    private function invalidateOpcache(): void
    {
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($this->path, true);
        }
    }
}
