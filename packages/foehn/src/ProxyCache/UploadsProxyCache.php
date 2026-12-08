<?php

declare(strict_types=1);

namespace Studiometa\Foehn\ProxyCache;

use Studiometa\Foehn\Config\ProxyCacheConfig;
use Studiometa\Foehn\Helpers\BucketOrigin;

/**
 * Purge objects of the uploads bucket from the nginx proxy cache.
 *
 * An object key such as `uploads/2016/06/photo.jpg` or
 * `cache/glide/2016/06/photo.jpg/600x400-crop-webp` gives the nginx key
 * `$proxy_host$uri` through {@see BucketOrigin::proxyCacheKey()}, and the key gives the
 * cache file through {@see NginxProxyCache}.
 *
 * It does nothing without a {@see ProxyCacheConfig::$directory}, or without a bucket:
 * with uploads on local disk, nginx has no proxy cache in front of them.
 */
final readonly class UploadsProxyCache
{
    public function __construct(
        private ProxyCacheConfig $config,
    ) {}

    /**
     * Whether a purge can do something. A caller that must list objects first, which
     * costs a request to the bucket, asks this before it lists them.
     */
    public function enabled(): bool
    {
        return $this->cache() !== null && BucketOrigin::fromEnvironment() !== null;
    }

    /**
     * Delete the cache file of each object.
     *
     * Call it after the objects are deleted or changed in the bucket, never before. A
     * request between a purge and the change in the bucket gets the old object from
     * the bucket, and nginx keeps it 30 more days.
     *
     * @param iterable<string> $objectKeys Keys in the bucket, without a leading slash.
     */
    public function forget(iterable $objectKeys): void
    {
        $cache = $this->cache();
        $origin = BucketOrigin::fromEnvironment();

        if ($cache === null || $origin === null) {
            return;
        }

        foreach ($objectKeys as $objectKey) {
            $cache->forget($origin->proxyCacheKey($objectKey));
        }
    }

    private function cache(): ?NginxProxyCache
    {
        $directory = $this->config->directory;

        return $directory === null || $directory === '' ? null : new NginxProxyCache($directory);
    }
}
