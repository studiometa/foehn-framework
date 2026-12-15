<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Config\TranslationConfig;

/**
 * The machine translation of the strings, with studiometa/foehn-translate. The theme is written in
 * English, and `languages/fr_FR.mo` is its French translation by a person: it wins over a machine
 * translation. A string that the French file does not have yet is translated into French by the engine.
 *
 * The `bergamot` driver needs `studiometa/foehn-bergamot`, which the demo does not install: without it,
 * the command says "skipped". `wp foehn-translate strings --from-memory` still writes the file.
 *
 * Run `wp foehn-translate strings` after a change to the strings of the theme. `wp foehn-translate content` translates the posts into drafts, and needs Polylang.
 */
return new TranslationConfig(source: 'en', languages: [
    'fr' => ['locale' => 'fr_FR'],
]);
