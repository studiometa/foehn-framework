<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Config\TranslationConfig;

// The config file that `TranslateStringsTest` copies to `theme/app/translation.config.php` for its run.
// Not named `*.config.php` here, so no config loader reads it in place. The fake driver needs no engine.
return new TranslationConfig(
    source: 'en',
    languages: [
        'de' => ['locale' => 'de_DE', 'driver' => 'fake'],
        'fr' => ['locale' => 'fr_FR', 'driver' => 'fake'],
    ],
);
