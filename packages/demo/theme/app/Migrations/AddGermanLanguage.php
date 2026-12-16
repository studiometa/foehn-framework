<?php

declare(strict_types=1);

namespace Demo\Migrations;

use Demo\Seeders\LanguageSeeder;
use Studiometa\Foehn\Contracts\MigratesUp;

/**
 * Adds German to a demo that has English and French.
 *
 * German is a machine translation (see app/translation.config.php): `wp foehn-translate run` writes its
 * content. This migration only adds the language, so that the run has a place to write. The posts, the
 * terms and the menus of the site do not change, and neither do the seeders run again.
 *
 * Steps:
 *
 * 1. Add the language, with the code of LanguageSeeder. Polylang must be active, as the first migration
 *    of the demo (AddFrenchTranslation) makes it.
 * 2. Delete the rewrite rules, so the next request builds them again. Polylang adds the rules of /de/.
 *
 * Idempotent: a site that has German, a new volume seeded by the entrypoint for example, is not changed.
 */
final class AddGermanLanguage implements MigratesUp
{
    public string $name = '2026-12-16_add_german_language';

    public function up(): void
    {
        LanguageSeeder::addLanguages();

        // See AddFrenchTranslation: WordPress builds the rules again with the new language.
        delete_option('rewrite_rules');
    }
}
