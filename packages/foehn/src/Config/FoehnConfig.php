<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Config;

use InvalidArgumentException;
use Studiometa\Foehn\Console\CliNamespace;

/**
 * Global configuration of Føhn: debug mode, opt-in hooks and the CLI namespace.
 *
 * ```php
 * // app/foehn.config.php
 * use Studiometa\Foehn\Config\FoehnConfig;
 *
 * return new FoehnConfig(
 *     debug: WP_DEBUG,
 *     hooks: [CleanHeadTags::class],
 * );
 * ```
 *
 * Each other concern has its own config file, so that a file for one environment
 * changes that concern only:
 * - `app/discovery.config.php` → DiscoveryConfig
 * - `app/image.config.php` → ImageConfig
 * - `app/logger.config.php` → LoggerConfig
 * - `app/errors.config.php` → ErrorsConfig
 * - `app/trace.config.php` → TraceConfig
 * - `app/prepublish-checks.config.php` → PrepublishChecksConfig
 * - `app/timber.config.php` → TimberConfig
 * - `app/rest.config.php` → RestConfig
 * - `app/page-cache.config.php` → PageCacheConfig
 *
 * A package may ship its own: studiometa/foehn-acf supplies the default
 * AcfConfig that way, and `app/acf.config.php` still overrides it.
 */
final readonly class FoehnConfig
{
    public function __construct(
        /**
         * Enable debug mode.
         * When enabled, reflection failures are logged via trigger_error().
         */
        public bool $debug = false,

        /**
         * Opt-in hook classes to activate.
         * @var list<class-string>
         */
        public array $hooks = [],

        /**
         * The WP-CLI command the project's own #[AsCliCommand] classes go under:
         * `wp app <name>` by default. The framework's commands stay under `wp foehn`,
         * and each other package's go under its own namespace. One word of lowercase
         * letters, digits, `-` and `_`, and not `foehn`: see CliNamespace::isValid().
         */
        public string $cliNamespace = 'app',
    ) {
        if (!CliNamespace::isValid($cliNamespace)) {
            throw new InvalidArgumentException(sprintf(
                '"%s" is not a valid cliNamespace: use %s.',
                $cliNamespace,
                CliNamespace::RULE,
            ));
        }
    }

    /**
     * Check if debug mode is enabled.
     */
    public function isDebugEnabled(): bool
    {
        return $this->debug;
    }
}
