<?php

declare(strict_types=1);

use Studiometa\Foehn\Translations\TextDomain;

/**
 * The entries of a `.po` or `.pot` file, by `msgid`: whether each is fuzzy, and its
 * translations. The header is left out.
 *
 * @return array<string, array{fuzzy: bool, translations: list<string>}>
 */
function foehnPoEntries(string $file): array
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

describe('TextDomain', function () {
    it('loads on init and again on each change of locale', function () {
        new TextDomain('foehn', __DIR__)->register();

        expect(array_column(array_column(wp_stub_get_calls('add_action'), 'args'), 'hook'))->toBe([
            'init',
            'change_locale',
        ]);
    });

    it('loads the file of the locale of the request', function () {
        $GLOBALS['wp_stub_locale'] = 'fr_FR';
        $directory = dirname(__DIR__, 3) . '/languages';

        expect(new TextDomain('foehn', $directory)->load())->toBeTrue();
        expect(wp_stub_get_calls('load_textdomain')[0]['args'] ?? null)->toBe([
            'domain' => 'foehn',
            'mofile' => $directory . '/foehn-fr_FR.mo',
            'locale' => 'fr_FR',
        ]);
    });

    it('loads the locale it is given', function () {
        new TextDomain('foehn', dirname(__DIR__, 3) . '/languages')->load('fr_FR');

        expect(wp_stub_get_calls('load_textdomain')[0]['args']['locale'] ?? null)->toBe('fr_FR');
    });

    it('loads the file of the project in place of the file of the package', function () {
        $file = WP_LANG_DIR . '/plugins/foehn-fr_FR.mo';
        is_dir(dirname($file)) || mkdir(dirname($file), 0o777, true);
        file_put_contents($file, '');

        try {
            expect(new TextDomain('foehn', dirname(__DIR__, 3) . '/languages')->load('fr_FR'))->toBeTrue();
            expect(wp_stub_get_calls('load_textdomain')[0]['args']['mofile'] ?? null)->toBe($file);
        } finally {
            unlink($file);
        }
    });

    it('loads the file of the project for a locale the package does not ship', function () {
        $file = WP_LANG_DIR . '/plugins/foehn-de_DE.mo';
        is_dir(dirname($file)) || mkdir(dirname($file), 0o777, true);
        file_put_contents($file, '');

        try {
            expect(new TextDomain('foehn', dirname(__DIR__, 3) . '/languages')->load('de_DE'))->toBeTrue();
            expect(wp_stub_get_calls('load_textdomain')[0]['args']['mofile'] ?? null)->toBe($file);
        } finally {
            unlink($file);
        }
    });

    it('loads a locale that has only a .l10n.php file', function () {
        $directory = sys_get_temp_dir() . '/foehn-l10n-' . getmypid();
        is_dir($directory) || mkdir($directory, 0o777, true);
        file_put_contents($directory . '/foehn-de_DE.l10n.php', '<?php return [];');

        try {
            expect(new TextDomain('foehn', $directory)->load('de_DE'))->toBeTrue();
            expect(wp_stub_get_calls('load_textdomain')[0]['args']['mofile'] ?? null)->toBe(
                $directory . '/foehn-de_DE.mo',
            );
        } finally {
            unlink($directory . '/foehn-de_DE.l10n.php');
            rmdir($directory);
        }
    });

    it('loads the .l10n.php file of the project in place of the file of the package', function () {
        $file = WP_LANG_DIR . '/plugins/foehn-fr_FR.l10n.php';
        is_dir(dirname($file)) || mkdir(dirname($file), 0o777, true);
        file_put_contents($file, '<?php return [];');

        try {
            expect(new TextDomain('foehn', dirname(__DIR__, 3) . '/languages')->load('fr_FR'))->toBeTrue();
            expect(wp_stub_get_calls('load_textdomain')[0]['args']['mofile'] ?? null)->toBe(
                WP_LANG_DIR . '/plugins/foehn-fr_FR.mo',
            );
        } finally {
            unlink($file);
        }
    });

    it('loads nothing for a locale without a file', function () {
        expect(new TextDomain('foehn', dirname(__DIR__, 3) . '/languages')->load('de_DE'))->toBeFalse();
        expect(wp_stub_get_calls('load_textdomain'))->toBe([]);
    });
});

describe('The French translation of the framework', function () {
    it('translates each string of foehn.pot', function () {
        $languages = dirname(__DIR__, 3) . '/languages';
        $template = foehnPoEntries($languages . '/foehn.pot');
        $french = foehnPoEntries($languages . '/foehn-fr_FR.po');
        $mo = (string) file_get_contents($languages . '/foehn-fr_FR.mo');

        expect($template)->toHaveKey('Loading…')->toHaveKey('Unable to load this section.');
        expect(array_keys($french))->toBe(array_keys($template));

        foreach ($french as $id => $entry) {
            expect($entry['fuzzy'])->toBeFalse("\"{$id}\" is fuzzy");

            foreach ($entry['translations'] as $translation) {
                expect($translation)->not->toBe('', "\"{$id}\" has no translation");
                expect(str_contains($mo, $translation))
                    ->toBeTrue("\"{$id}\" is not in the .mo file: run scripts/translations.sh");
            }
        }
    });
});
