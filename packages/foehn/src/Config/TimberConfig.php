<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Config;

use InvalidArgumentException;
use Studiometa\Foehn\Helpers\Env;

/**
 * Configuration for Timber.
 *
 * Create a config file in your app directory:
 *
 * ```php
 * // app/timber.config.php
 * use Studiometa\Foehn\Config\TimberConfig;
 *
 * return new TimberConfig(
 *     templatesDir: ['views', 'templates'],
 *     twigCache: 'production',
 * );
 * ```
 */
final readonly class TimberConfig
{
    /** The value of `twigCache` that turns the cache on in the `production` environment only. */
    public const string TWIG_CACHE_IN_PRODUCTION = 'production';

    /**
     * @param string[] $templatesDir Timber templates directory names
     * @param bool|'production' $twigCache Keep the compiled Twig templates in
     *        `wp-content/cache/foehn/twig`. `true` turns the cache on, `false` turns it off,
     *        and `'production'` turns it on in the `production` environment only. When the
     *        cache is on, Twig does not see a template that changes on the server until
     *        `wp foehn cache:clear` runs.
     */
    public function __construct(
        public array $templatesDir = ['templates'],
        public bool|string $twigCache = self::TWIG_CACHE_IN_PRODUCTION,
    ) {
        // The docblock type allows only 'production', but a config file is not analysed
        // and can give another string, such as 'prod'.
        // @mago-expect analysis:docblock-type-contradiction
        if (is_string($twigCache) && $twigCache !== self::TWIG_CACHE_IN_PRODUCTION) {
            throw new InvalidArgumentException(sprintf(
                "TimberConfig::\$twigCache must be true, false or '%s', '%s' given.",
                self::TWIG_CACHE_IN_PRODUCTION,
                // @mago-expect analysis:docblock-type-contradiction
                $twigCache,
            ));
        }
    }

    /**
     * Whether Twig keeps its compiled templates in this environment.
     */
    public function cachesTwig(): bool
    {
        if (is_bool($this->twigCache)) {
            return $this->twigCache;
        }

        return Env::isProduction();
    }
}
