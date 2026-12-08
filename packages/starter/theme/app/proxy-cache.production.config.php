<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\ProxyCacheConfig;

/**
 * Purge of the nginx proxy cache in front of the uploads bucket.
 *
 * The runtime image (ghcr.io/studiometa/foehn-wordpress) keeps each media and each image
 * transform 30 days in this nginx zone. With this file, Føhn deletes the cache file of
 * a deleted media, and of the transforms that `ImageCacheHooks` forgets. The purge does
 * nothing while the uploads stay on local disk (no `S3_UPLOADS_BUCKET`).
 *
 * On another server, give the directory of its zone. The zone must have `levels=1:2`,
 * the rules must use `proxy_cache_key $proxy_host$uri;`, and PHP must run as the user of
 * the nginx workers.
 *
 * See https://studiometa.github.io/foehn-framework/guide/images#purge-of-the-nginx-cache
 */
return new ProxyCacheConfig(directory: '/var/cache/nginx/uploads');
