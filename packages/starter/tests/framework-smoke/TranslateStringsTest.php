<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Site;

/**
 * `wp foehn-translate strings` in a real WordPress: it writes
 * `WP_LANG_DIR/themes/starter-theme-<locale>.l10n.php`, WordPress loads it in the locale of the
 * request, a string that the theme translates itself stays as the theme has it, and
 * `--from-memory` writes the file again with no engine.
 *
 * The starter does not ship the package: CI adds it for this suite. Without it, or without ddev, every
 * test is skipped. The config uses the `fake` driver, which puts `[<code>]` before a text. German has
 * no translation in the starter, so all its strings are machine translated. French has one, which wins.
 */

const TRANSLATE = 'wp eval-file tests/framework-smoke/fixtures/translate-strings.php';
const TRANSLATE_CONFIG = 'theme/app/translation.config.php';

/**
 * The strings of the theme in a locale, as the fixture prints them.
 *
 * @return array<string, string>|null
 */
function smokeTranslated(string $locale): ?array
{
    $hook = '--exec=' . escapeshellarg("WP_CLI::add_wp_hook('locale', static fn(): string => '" . $locale . "');");

    return json_decode((string) Site::wp(TRANSLATE . ' strings ' . $hook), true);
}

function translateCleanUp(): void
{
    if (is_file(Site::path(TRANSLATE_CONFIG))) {
        unlink(Site::path(TRANSLATE_CONFIG));
    }

    Site::wp(TRANSLATE . ' teardown');
}

beforeAll(function () {
    if (!Site::isRunning() || Site::wp(TRANSLATE . ' installed') !== '1') {
        return;
    }

    translateCleanUp();
    copy(__DIR__ . '/fixtures/translate-config.php', Site::path(TRANSLATE_CONFIG));
    Site::wp('wp foehn discovery:clear');
});

afterAll(function () {
    if (!Site::isRunning() || Site::wp(TRANSLATE . ' installed') !== '1') {
        return;
    }

    translateCleanUp();
    Site::wp('wp foehn discovery:clear');
});

beforeEach(function () {
    Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.');
    Site::wp(TRANSLATE . ' installed') === '1'
        || $this->markTestSkipped('studiometa/foehn-translate is not installed in the starter.');
});

it('writes the translation file of a language from the strings of the theme', function () {
    $result = Site::run('wp foehn-translate strings --locale=de');

    expect($result['status'])->toBe(0, $result['output']);
    expect($result['output'])->toContain('de (de_DE)', '0 from the theme', '0 rejected', '1 translation file written.');
    expect(json_decode((string) Site::wp(TRANSLATE . ' files'), true))
        ->toContain('starter-theme-de_DE.l10n.php', 'memory-en-de.php');
});

it('prints the machine translations in the locale of the request, with placeholders and plural forms', function () {
    expect(smokeTranslated('de_DE'))->toBe([
        'locale' => 'de_DE',
        'missing' => '[de] Page not found',
        'plural' => '[de] 3 results found.',
        'placeholder' => '[de] by Ada',
    ]);
});

it('keeps the translation of the theme over a machine translation', function () {
    $result = Site::run('wp foehn-translate strings --locale=fr');

    expect($result['status'])->toBe(0, $result['output']);
    expect(smokeTranslated('fr_FR'))->toMatchArray(['locale' => 'fr_FR', 'missing' => 'Page introuvable']);
});

it('writes the files again from the memory with no engine', function () {
    Site::wp(TRANSLATE . ' forget-themes');

    $result = Site::run('wp foehn-translate strings --from-memory');

    expect($result['status'])->toBe(0, $result['output']);
    expect($result['output'])->toContain('2 translation files written.');
    expect(smokeTranslated('de_DE'))->toMatchArray(['missing' => '[de] Page not found']);
});
