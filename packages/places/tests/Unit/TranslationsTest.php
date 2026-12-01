<?php

declare(strict_types=1);

use Studiometa\Foehn\Places\Hooks\PlacesHooks;

/**
 * The entries of a `.po` or `.pot` file, by `msgid`: whether each is fuzzy, and its
 * translations. The header is left out.
 *
 * @return array<string, array{fuzzy: bool, translations: list<string>}>
 */
function placesPoEntries(string $file): array
{
    $entries = [];
    $unquote = static fn(string $value): string => stripcslashes(substr($value, 1, -1));

    foreach (preg_split('/\n{2,}/', trim((string) file_get_contents($file))) ?: [] as $block) {
        if (preg_match('/^msgid (".*")$/m', $block, $id) !== 1 || $id[1] === '""') {
            continue;
        }

        preg_match_all('/^msgstr(?:\[\d\])? (".*")$/m', $block, $translations);

        $entries[$unquote($id[1])] = [
            'fuzzy' => str_contains($block, '#, fuzzy'),
            'translations' => array_map($unquote, $translations[1]),
        ];
    }

    return $entries;
}

beforeEach(function () {
    wp_stub_reset();
    unset($GLOBALS['wp_stub_locale']);
});

afterEach(function () {
    unset($GLOBALS['wp_stub_locale']);
});

describe('The foehn-places text domain', function () {
    it('loads the file of the locale of the request on init', function () {
        $GLOBALS['wp_stub_locale'] = 'fr_FR';

        new ReflectionClass(PlacesHooks::class)->newInstanceWithoutConstructor()->loadTranslations();

        expect(wp_stub_get_calls('load_textdomain')[0]['args'] ?? null)->toBe([
            'domain' => 'foehn-places',
            'mofile' => PlacesHooks::LANGUAGES . '/foehn-places-fr_FR.mo',
            'locale' => 'fr_FR',
        ]);
        expect(PlacesHooks::LANGUAGES . '/foehn-places-fr_FR.mo')->toBeReadableFile();
    });

    it('loads the new locale after switch_to_locale()', function () {
        new ReflectionClass(PlacesHooks::class)->newInstanceWithoutConstructor()->reloadTranslations('fr_FR');

        expect(wp_stub_get_calls('load_textdomain')[0]['args']['locale'] ?? null)->toBe('fr_FR');
    });

    it('loads nothing in English', function () {
        new ReflectionClass(PlacesHooks::class)->newInstanceWithoutConstructor()->loadTranslations();

        expect(wp_stub_get_calls('load_textdomain'))->toBe([]);
    });

    it('translates each string of foehn-places.pot into French', function () {
        $template = placesPoEntries(PlacesHooks::LANGUAGES . '/foehn-places.pot');
        $french = placesPoEntries(PlacesHooks::LANGUAGES . '/foehn-places-fr_FR.po');
        $mo = (string) file_get_contents(PlacesHooks::LANGUAGES . '/foehn-places-fr_FR.mo');

        expect($template)->toHaveKey('%d place')->toHaveKey('List')->toHaveKey('Map');
        expect(array_keys($french))->toBe(array_keys($template));
        expect($french['%d place']['translations'])->toBe(['%d lieu', '%d lieux']);

        foreach ($french as $id => $entry) {
            expect($entry['fuzzy'])->toBeFalse("\"{$id}\" is fuzzy");

            foreach ($entry['translations'] as $translation) {
                expect($translation)->not->toBe('', "\"{$id}\" has no translation");
                expect(str_contains($mo, $translation))->toBeTrue("\"{$id}\" is not in the .mo file: run scripts/translations.sh");
            }
        }
    });
});
