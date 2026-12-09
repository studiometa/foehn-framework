<?php

declare(strict_types=1);

namespace App\Hooks;

use Studiometa\Foehn\Attributes\AsAction;

/**
 * A warning in the theme's own code on the home page, that `SmokeCommandTest` copies
 * to `theme/app/Hooks/` for its file. PHP shows nothing on the page: only the error
 * log has it.
 */
final class SmokeWarning
{
    #[AsAction('template_redirect')]
    public function warn(): void
    {
        if (is_front_page() || is_home()) {
            trigger_error('Smoke command warning', E_USER_WARNING);
        }
    }
}
