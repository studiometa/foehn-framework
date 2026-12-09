<?php

declare(strict_types=1);

namespace Studiometa\FoehnScaffold;

use Composer\Plugin\Capability\CommandProvider as CommandProviderCapability;
use Studiometa\FoehnScaffold\Command\ScaffoldCommand;

/**
 * Adds `composer foehn:scaffold`.
 */
final class CommandProvider implements CommandProviderCapability
{
    public function getCommands(): array
    {
        return [new ScaffoldCommand()];
    }
}
