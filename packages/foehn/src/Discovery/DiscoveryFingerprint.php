<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Discovery;

use Psr\Cache\CacheItemPoolInterface;
use Studiometa\Foehn\Errors\ServiceAttributes;
use Studiometa\Foehn\Helpers\Env;
use Tempest\Discovery\DiscoveryLocation;
use Throwable;

/**
 * The code that a discovery cache was written for.
 *
 * {@see StaleDiscoveryCache} finds an entry that names a deleted class. It cannot
 * find a class that a deploy added, because no entry names it. So the cache keeps
 * this fingerprint next to its entries, and {@see DiscoveryRunner} scans again when
 * the fingerprint of the code is not the stored one.
 *
 * The fingerprint is cheap on each request. It does not read the discovered files.
 * It reads three values:
 *
 * - `composerLock`: the hash of the `composer.lock` file of the project.
 * - `release`: `service.version` in `OTEL_RESOURCE_ATTRIBUTES`, the release that
 *   error entries also show ({@see ServiceAttributes}).
 * - `project`: the version and the Git commit of the project, as Composer wrote them
 *   in `vendor/composer/installed.php` at the last `composer install`.
 *
 * A value that is not known is null.
 */
final class DiscoveryFingerprint
{
    /** The pool key of the stored fingerprint. A location key is a hash, so it cannot be the same. */
    public const string KEY = 'foehn-fingerprint';

    /** @var array{composerLock: string|null, release: string|null, project: string|null}|null */
    private ?array $parts = null;

    public function __construct(
        private readonly DiscoveryLocations $locations,
    ) {}

    /**
     * The values that make the fingerprint. Read once for each process.
     *
     * @return array{composerLock: string|null, release: string|null, project: string|null}
     */
    public function parts(): array
    {
        if ($this->parts !== null) {
            return $this->parts;
        }

        $root = $this->locations->resolveRootPath();
        $resource = ServiceAttributes::resourceAttributes(Env::value('OTEL_RESOURCE_ATTRIBUTES') ?? '');

        return $this->parts = [
            'composerLock' => self::composerLockHash($root),
            'release' => $resource['service.version'] ?? null,
            'project' => self::projectVersion($root),
        ];
    }

    /**
     * The fingerprint of the code that runs now.
     */
    public function value(): string
    {
        return hash('xxh128', serialize($this->parts()));
    }

    /**
     * The fingerprint stored with the cache, or null when the pool has none.
     */
    public function stored(CacheItemPoolInterface $pool): ?string
    {
        $stored = $pool->getItem(self::KEY)->get();

        return is_string($stored) ? $stored : null;
    }

    /**
     * Whether the pool holds entries that were written for other code.
     *
     * An entry with no stored fingerprint is outdated too: it comes from an earlier
     * Føhn, or from a copy of the cache. An empty pool is not outdated.
     *
     * @param list<DiscoveryLocation> $locations
     */
    public function isOutdated(CacheItemPoolInterface $pool, array $locations): bool
    {
        if ($this->stored($pool) === $this->value()) {
            return false;
        }

        return array_any($locations, static fn(DiscoveryLocation $location): bool => $pool->hasItem($location->key));
    }

    /**
     * Store the fingerprint of the code that runs now, when the pool does not hold it.
     *
     * A pool that cannot be written answers false and does not throw: a read-only
     * cache directory is a deployment choice, and discovery then scans on each
     * request.
     */
    public function save(CacheItemPoolInterface $pool): bool
    {
        if ($this->stored($pool) === $this->value()) {
            return true;
        }

        return $pool->save($pool->getItem(self::KEY)->set($this->value()));
    }

    private static function composerLockHash(?string $root): ?string
    {
        $file = $root === null ? null : $root . '/composer.lock';

        if ($file === null || !is_file($file)) {
            return null;
        }

        $hash = hash_file('xxh128', $file);

        return $hash === false ? null : $hash;
    }

    /**
     * The version and the commit of the root package, such as `dev-main@1a2b3c4…`.
     *
     * Read from the file of the project, not from Composer\InstalledVersions: under
     * WP-CLI, that class can be the one of the WP-CLI Phar.
     */
    private static function projectVersion(?string $root): ?string
    {
        $file = $root === null ? null : $root . '/vendor/composer/installed.php';

        if ($file === null || !is_file($file)) {
            return null;
        }

        try {
            $installed = include $file;
        } catch (Throwable) {
            return null;
        }

        $package = is_array($installed) ? $installed['root'] ?? null : null;

        if (!is_array($package)) {
            return null;
        }

        $parts = [];

        foreach ([$package['pretty_version'] ?? null, $package['reference'] ?? null] as $part) {
            if (!(is_string($part) && $part !== '')) {
                continue;
            }

            $parts[] = $part;
        }

        return $parts === [] ? null : implode('@', $parts);
    }
}
