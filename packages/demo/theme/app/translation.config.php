<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Config\TranslationConfig;

/**
 * The machine translation of the demo, with studiometa/foehn-translate and studiometa/foehn-bergamot.
 *
 * The theme is written in English. French is a translation by a person: the seeders write the French
 * posts, terms and menus, and `languages/fr_FR.mo` has the French strings. Føhn does not translate
 * French content that exists, and a string that `fr_FR.mo` has wins over the engine. So French is here
 * for the strings that the file does not have yet. The engine of the demo has the pairs `en-de` and `en-fr`
 * (see `extra.foehn-bergamot` in composer.json), so a new French string gets a machine translation.
 *
 * German is a machine translation of everything: the strings, the terms, the posts with their fields
 * (see the `translation` of each field, which writes wpml-config.xml), the menus and the translatable settings. A new translation is published at once
 * (`postStatus`), and the pages tell the visitor that a machine translated them (see the notice in
 * templates/layouts/base.twig). A person reviews the German in the admin, and fixes what is wrong.
 * See "Machine translation" in the README of the demo.
 *
 * `cron` turns on the daily job. It translates the new and the changed content of the English site for
 * `cronTimeBudget` seconds a day. The deploy runs `wp foehn-translate run` too (config/forge/deploy.sh).
 *
 * Run `wp foehn-translate strings` after a change to the strings of the theme.
 */
return new TranslationConfig(
    source: 'en',
    languages: [
        'fr' => ['locale' => 'fr_FR'],
        'de' => ['locale' => 'de_DE'],
    ],
    postStatus: 'publish',
    cron: true,
);
