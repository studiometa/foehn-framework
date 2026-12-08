<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\DiscoveryConfig;
use Tempest\Discovery\DiscoveryCacheStrategy;

/**
 * Discovery cache.
 *
 * Cache every discovery, the framework's and the theme's. `wp foehn discovery:clear`
 * empties the cache, and the installer clears it on each `composer install`. To scan
 * the classes on each request in development, add an `app/discovery.local.config.php`
 * with `DiscoveryCacheStrategy::NONE`.
 */
return new DiscoveryConfig(cacheStrategy: DiscoveryCacheStrategy::FULL);
