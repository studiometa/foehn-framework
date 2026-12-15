<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Config\TranslationConfig;

/**
 * The default TranslationConfig, shipped by the package that owns it: no language, so nothing is
 * translated. A project's own `app/translation.config.php` overrides it.
 */
return new TranslationConfig();
