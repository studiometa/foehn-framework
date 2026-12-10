<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Config;

use Closure;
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
 *     hooks: [
 *         CleanHeadTags::class,
 *         new GenericLoginErrors(message: 'Wrong login.'),
 *     ],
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
         * Opt-in hook classes to activate: a class name, or an instance of the class
         * with its options. HookDiscovery registers the methods of the instance, so
         * its options apply. A class name gives the default options.
         *
         * Give each class one time only. The discovery cache keeps class names, not
         * instances, so an instance works with the production cache.
         *
         * @var list<class-string|object>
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
        self::validateHooks($hooks);

        if (!CliNamespace::isValid($cliNamespace)) {
            throw new InvalidArgumentException(sprintf(
                '"%s" is not a valid cliNamespace: use %s.',
                $cliNamespace,
                CliNamespace::RULE,
            ));
        }
    }

    /**
     * The class names of the opt-in hooks, in the order of `hooks`.
     *
     * @return list<string>
     */
    public function hookClasses(): array
    {
        return array_map(static fn(string|object $hook): string => is_object($hook)
            ? $hook::class
            : $hook, $this->hooks);
    }

    /**
     * The opt-in hooks that `hooks` gives as configured instances.
     *
     * @return list<object>
     */
    public function hookInstances(): array
    {
        return array_values(array_filter($this->hooks, is_object(...)));
    }

    /**
     * Refuse an entry that is not a class name or an instance, and an instance whose
     * class is also in another entry: the container keeps one instance for each class.
     *
     * @param array<array-key, mixed> $hooks
     */
    private static function validateHooks(array $hooks): void
    {
        if (!array_is_list($hooks)) {
            throw new InvalidArgumentException('FoehnConfig hooks must be a list of class names and hook instances.');
        }

        $classes = [];

        foreach ($hooks as $index => $hook) {
            if ($hook instanceof Closure || !is_string($hook) && !is_object($hook)) {
                throw new InvalidArgumentException(sprintf(
                    'FoehnConfig hooks[%d] is %s. Give a class name, such as CleanHeadTags::class, or an instance, such as new CleanHeadTags().',
                    $index,
                    $hook instanceof Closure ? 'a closure' : get_debug_type($hook),
                ));
            }

            $classes[] = is_object($hook) ? $hook::class : $hook;
        }

        foreach ($hooks as $hook) {
            if (!is_object($hook)) {
                continue;
            }

            $count = count(array_keys($classes, $hook::class, true));

            if ($count > 1) {
                throw new InvalidArgumentException(sprintf(
                    'FoehnConfig hooks gives %s %d times. Give it one time only: as an instance when it has options, or as a class name.',
                    $hook::class,
                    $count,
                ));
            }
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
