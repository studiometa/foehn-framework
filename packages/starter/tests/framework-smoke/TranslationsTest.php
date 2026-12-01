<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Site;

/**
 * The French translation the framework ships, in a real WordPress.
 *
 * The unit suite proves that `TextDomain` calls `load_textdomain()` with the right file.
 * Only a real site shows that WordPress reads the file, in the locale of the request and
 * after `switch_to_locale()`.
 */

const TRANSLATIONS = 'wp eval-file tests/framework-smoke/fixtures/translations.php';

const FRENCH = [
    'locale' => 'fr_FR',
    'loading' => 'Chargement…',
    'error' => 'Impossible de charger cette section.',
    'login' => 'Les identifiants saisis sont incorrects.',
];

beforeEach(function () {
    Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.');
});

/**
 * @return array<string, string>|null
 */
function smokeTranslations(string $arguments = ''): ?array
{
    $output = (string) Site::wp(trim(TRANSLATIONS . ' ' . $arguments));

    return json_decode($output, true);
}

it('prints the English strings in English', function () {
    expect(smokeTranslations())->toBe([
        'locale' => 'en_US',
        'loading' => 'Loading…',
        'error' => 'Unable to load this section.',
        'login' => 'The credentials you entered are incorrect.',
    ]);
});

it('prints the French strings when the locale of the request is French', function () {
    // Before WordPress loads, so the locale is French on `init`, as with Polylang on
    // a French page.
    $french = '--exec=' . escapeshellarg("WP_CLI::add_wp_hook('locale', static fn(): string => 'fr_FR');");

    expect(smokeTranslations($french))->toBe(FRENCH);
});

it('prints the French strings after switch_to_locale()', function () {
    // WordPress switches only to a language it has, and reads the list when it loads.
    // The starter has no French core files.
    $available = '--exec=' . escapeshellarg(
        "WP_CLI::add_wp_hook('get_available_languages', static fn(array \$languages): array => [...\$languages, 'fr_FR']);",
    );

    expect(smokeTranslations('switch fr_FR ' . $available))->toBe(FRENCH);
});
