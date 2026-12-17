<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Hooks;

use Studiometa\Foehn\Config\FoehnConfig;
use Studiometa\Foehn\Console\WpCli;

/**
 * Finds out whether the project registered {@see TranslateHooks}, and tells a command user when it did not.
 */
final readonly class HooksCheck
{
    public function __construct(
        private FoehnConfig $config,
    ) {}

    public function registered(): bool
    {
        return in_array(TranslateHooks::class, $this->config->hookClasses(), true);
    }

    /**
     * Print a warning when the hooks are not registered.
     */
    public function warn(WpCli $cli): void
    {
        if (!$this->registered()) {
            $cli->warning(self::MESSAGE);
        }
    }

    public const string MESSAGE = 'TranslateHooks is not in FoehnConfig::$hooks. Polylang copies the meta of Føhn from a source to its translations, so the review states are wrong, and the review tools of the admin do not run. Add Studiometa\\Foehn\\Translate\\Hooks\\TranslateHooks::class to the hooks in app/foehn.config.php, then run "wp foehn discovery:clear".';
}
