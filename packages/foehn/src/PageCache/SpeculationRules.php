<?php

declare(strict_types=1);

namespace Studiometa\Foehn\PageCache;

use Studiometa\Foehn\Config\SpeculationEagerness;

/**
 * The eagerness of the speculation rules of WordPress, while the page cache is on.
 *
 * With the cache on, a prefetch is a hit on a stored file. WordPress keeps its own
 * default (`conservative`) when a site has a page cache, so the cache sets a default
 * of its own. It changes only the default: WordPress (6.8 and later) puts `auto` in
 * the configuration, and this filter replaces only `auto`.
 */
final readonly class SpeculationRules
{
    /**
     * WordPress reads its own default from this constant or environment variable.
     */
    public const OVERRIDE = 'WP_SPECULATIVE_LOADING_DEFAULT_EAGERNESS';

    public function __construct(
        private SpeculationEagerness $eagerness,
    ) {}

    public function register(): void
    {
        // Priority 0: a plugin that sets an eagerness on the default priority wins.
        add_filter('wp_speculation_rules_configuration', $this->configure(...), 0, 1);
    }

    /**
     * Set the eagerness, unless something else already did.
     *
     * Not changed: `null` (speculative loading off), an eagerness that is not `auto`,
     * and a site that sets the WordPress constant or environment variable.
     */
    public function configure(mixed $config): mixed
    {
        if (!is_array($config) || ($config['eagerness'] ?? 'auto') !== 'auto' || self::hasOverride()) {
            return $config;
        }

        $config['eagerness'] = $this->eagerness->value;

        return $config;
    }

    private static function hasOverride(): bool
    {
        return defined(self::OVERRIDE) || getenv(self::OVERRIDE) !== false;
    }
}
