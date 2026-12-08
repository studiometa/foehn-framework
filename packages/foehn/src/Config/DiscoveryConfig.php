<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Config;

use Tempest\Discovery\DiscoveryCacheStrategy;

/**
 * Configuration of the discovery cache.
 *
 * ```php
 * // app/discovery.config.php
 * use Studiometa\Foehn\Config\DiscoveryConfig;
 * use Tempest\Discovery\DiscoveryCacheStrategy;
 *
 * return new DiscoveryConfig(cacheStrategy: DiscoveryCacheStrategy::FULL);
 * ```
 *
 * The kernel reads it after the config files and before discovery runs, so an
 * environment file such as `discovery.local.config.php` can turn the cache off.
 */
final readonly class DiscoveryConfig
{
    public function __construct(
        /**
         * Discovery cache strategy.
         * - 'full': Cache all discoveries (vendor + app)
         * - 'partial': Cache only vendor discoveries
         * - 'none': Disable caching (development)
         */
        public DiscoveryCacheStrategy $cacheStrategy = DiscoveryCacheStrategy::NONE,

        /**
         * Path to store discovery cache files.
         * Defaults to wp-content/cache/foehn/discovery
         */
        public ?string $cachePath = null,
    ) {}

    /**
     * Check if discovery caching is enabled.
     */
    public function isCacheEnabled(): bool
    {
        return $this->cacheStrategy->isEnabled();
    }

    /**
     * Get the discovery cache path.
     */
    public function getCachePath(): string
    {
        if ($this->cachePath !== null) {
            return $this->cachePath;
        }

        if (defined('WP_CONTENT_DIR')) {
            return constant('WP_CONTENT_DIR') . '/cache/foehn/discovery';
        }

        // Outside WordPress (tests)
        return sys_get_temp_dir() . '/foehn/discovery';
    }
}
