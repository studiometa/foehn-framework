<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Config;

/**
 * The nginx proxy cache in front of the uploads bucket, which Føhn empties for each
 * changed object.
 *
 * nginx keeps a media file and an image transform 30 days in its proxy cache. When an
 * image is deleted, or when `ImageCacheHooks` forgets its transforms, Føhn deletes the
 * objects in the bucket. Without a purge, nginx continues to serve the old objects
 * until the cache entry expires. With a directory here, Føhn also deletes the cache
 * file of each object. nginx OSS has no purge command: a missing cache file is a miss,
 * and the next request goes to the bucket.
 *
 * ```php
 * // app/proxy-cache.production.config.php
 * use Studiometa\Foehn\Config\ProxyCacheConfig;
 *
 * return new ProxyCacheConfig(directory: '/var/cache/nginx/uploads');
 * ```
 *
 * The nginx rules must agree with Føhn on three points:
 *
 * - the key is `proxy_cache_key $proxy_host$uri;`;
 * - the zone has `levels=1:2`;
 * - PHP can delete the files of the zone: the nginx workers and PHP-FPM run as the same
 *   user. The runtime image does this.
 *
 * See docs/guide/images.md, "Purge of the nginx cache".
 */
final readonly class ProxyCacheConfig
{
    public function __construct(
        /**
         * The path of the zone, as in `proxy_cache_path`. Null: no purge.
         */
        public ?string $directory = null,
    ) {}
}
