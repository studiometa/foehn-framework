<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\ProxyCacheConfig;

/**
 * Purge of the nginx proxy cache in front of the uploads bucket.
 *
 * In production the demo is a Forge site. tools/devops declares the zone `uploads` once
 * for the server, in `/var/cache/nginx/uploads` with `levels=1:2`, and
 * config/forge/production/nginx.conf uses it for the media and for `/_image/`, with the
 * key `$proxy_host$uri`. With this file, deleting a media in the admin, or a change that
 * makes `ImageCacheHooks` forget the transforms of a plate, also deletes their nginx
 * cache files. Without it, nginx serves them for 30 more days.
 *
 * See docs/guide/images.md, "Purge of the nginx cache".
 */
return new ProxyCacheConfig(directory: '/var/cache/nginx/uploads');
