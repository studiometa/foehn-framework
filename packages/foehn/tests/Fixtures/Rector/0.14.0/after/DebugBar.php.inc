<?php

declare(strict_types=1);

namespace App\Hooks;

use Studiometa\Foehn\Attributes\AsAction;
use Studiometa\Foehn\Kernel;

final class DebugBar
{
    #[AsAction('wp_footer')]
    public function render(): void
    {
        if (!Kernel::getInstance()->get(\Studiometa\Foehn\Config\FoehnConfig::class)->debug) {
            return;
        }

        $kernel = Kernel::getInstance();

        printf('<!-- %d opt-in hooks -->', count($kernel->get(\Studiometa\Foehn\Config\FoehnConfig::class)->hooks));
    }
}
