<?php

declare(strict_types=1);

use Studiometa\Foehn\Bergamot\Bergamot;
use Studiometa\Foehn\Console\WpCli;
use Studiometa\Foehn\Translate\Config\TranslationConfig;
use Studiometa\Foehn\Translate\Console\StringsCommand;
use Studiometa\Foehn\Translate\Drivers\Translators;
use Studiometa\Foehn\Translate\PhpFile;

/**
 * The messages that the command wrote to WP-CLI, by kind.
 *
 * @return list<string>
 */
function stringsCommandMessages(string $kind): array
{
    $messages = [];

    foreach ($GLOBALS['wp_stub_calls'] as $call) {
        if ($call['function'] === 'wp_cli_' . $kind) {
            $messages[] = $call['args']['message'];
        }
    }

    return $messages;
}

/**
 * @param array<string, string> $assocArgs
 */
function runStringsCommand(TranslationConfig $config, array $assocArgs = []): void
{
    (new StringsCommand(new WpCli(), $config, new Translators()))([], $assocArgs);
}

beforeEach(function () {
    wp_stub_reset();
    $this->directory = translateTempDirectory();
    $this->theme = $this->directory . '/theme';
    $this->languages = $this->directory . '/languages';
    mkdir($this->theme, 0o777, true);
    $GLOBALS['wp_stub_stylesheet_directory'] = $this->theme;
    file_put_contents($this->theme . '/Hooks.php', "<?php __('Hello', 'test-theme'); __('Bye', 'test-theme');");
});

afterEach(function () {
    unset($GLOBALS['wp_stub_stylesheet_directory']);
    translateRemoveDirectory($this->directory);
});

describe('StringsCommand', function () {
    it('warns when the config has no language', function () {
        runStringsCommand(new TranslationConfig(directory: $this->languages));

        expect(stringsCommandMessages('warning'))->toBe(['TranslationConfig has no language: there is nothing to translate.']);
        expect(stringsCommandMessages('success'))->toBe([]);
    });

    it('gives the error of a language that is not in the config', function () {
        $config = new TranslationConfig(languages: ['fr' => ['locale' => 'fr_FR', 'driver' => 'fake']], directory: $this->languages);

        runStringsCommand($config, ['locale' => 'es']);

        expect(stringsCommandMessages('error')[0])->toContain('The language "es" is not in TranslationConfig::$languages');
        expect(is_dir($this->languages))->toBeFalse();
    });

    it('translates each text domain of the config', function () {
        file_put_contents($this->theme . '/Other.php', "<?php __('Search', 'other-domain');");
        $config = new TranslationConfig(
            languages: ['fr' => ['locale' => 'fr_FR', 'driver' => 'fake']],
            directory: $this->languages,
            textDomains: ['test-theme', 'other-domain'],
        );

        runStringsCommand($config);

        expect(PhpFile::read($this->languages . '/themes/other-domain-fr_FR.l10n.php')['messages'])->toBe(['Search' => '[fr] Search']);
        expect(is_file($this->languages . '/themes/test-theme-fr_FR.l10n.php'))->toBeTrue();
    });

    it('warns when WordPress does not read the format of the files of a text domain', function () {
        add_filter('translation_file_format', static fn(): string => 'mo');

        runStringsCommand(new TranslationConfig(languages: ['fr' => ['locale' => 'fr_FR', 'driver' => 'fake']], directory: $this->languages));

        expect(stringsCommandMessages('warning')[0])->toContain('asks for ".mo" files');
    });

    it('translates the strings of the theme and writes one file for each language', function () {
        $config = new TranslationConfig(
            languages: ['fr' => ['locale' => 'fr_FR', 'driver' => 'fake'], 'de' => ['locale' => 'de_DE', 'driver' => 'fake']],
            directory: $this->languages,
        );

        runStringsCommand($config);

        $fr = PhpFile::read($this->languages . '/themes/test-theme-fr_FR.l10n.php');

        expect($fr['messages'])->toBe(['Bye' => '[fr] Bye', 'Hello' => '[fr] Hello']);
        expect(is_file($this->languages . '/themes/test-theme-de_DE.l10n.php'))->toBeTrue();
        expect(stringsCommandMessages('log'))->toBe([
            '2 strings of the text domain "test-theme".',
            'fr (fr_FR): 0 from the theme, 0 from the memory, 2 translated, 0 rejected, 0 untranslated.',
            'de (de_DE): 0 from the theme, 0 from the memory, 2 translated, 0 rejected, 0 untranslated.',
        ]);
        expect(stringsCommandMessages('success'))->toBe(['2 translation files written.']);
    });

    it('translates one language, in the given domain, and uses the singular of the messages', function () {
        file_put_contents($this->theme . '/Other.php', "<?php __('Only', 'other');");
        $config = new TranslationConfig(
            languages: ['fr' => ['locale' => 'fr_FR', 'driver' => 'fake'], 'de' => ['locale' => 'de_DE', 'driver' => 'fake']],
            directory: $this->languages,
        );

        runStringsCommand($config, ['locale' => 'fr', 'domain' => 'other']);

        expect(is_file($this->languages . '/themes/other-fr_FR.l10n.php'))->toBeTrue();
        expect(glob($this->languages . '/themes/*.l10n.php'))->toHaveCount(1);
        expect(stringsCommandMessages('log')[0])->toBe('1 string of the text domain "other".');
        expect(stringsCommandMessages('success'))->toBe(['1 translation file written.']);
    });

    it('translates one language with --language, and keeps --locale as its old name', function () {
        $config = new TranslationConfig(
            languages: ['fr' => ['locale' => 'fr_FR', 'driver' => 'fake'], 'de' => ['locale' => 'de_DE', 'driver' => 'fake']],
            directory: $this->languages,
        );

        runStringsCommand($config, ['language' => 'de']);

        expect(glob($this->languages . '/themes/*.l10n.php'))->toBe([$this->languages . '/themes/test-theme-de_DE.l10n.php']);

        runStringsCommand($config, ['locale' => 'fr']);

        expect(glob($this->languages . '/themes/*.l10n.php'))->toHaveCount(2);
        expect(stringsCommandMessages('log'))->toContain('de (de_DE): 0 from the theme, 0 from the memory, 2 translated, 0 rejected, 0 untranslated.');
        expect(implode("\n", stringsCommandMessages('log')))->toContain('fr (fr_FR)');
    });

    it('names each rejected string with the reason', function () {
        // The pair puts a placeholder in the text of the fake translator, so that the check refuses each translation.
        $config = new TranslationConfig(
            languages: ['fr' => ['locale' => 'fr_FR', 'driver' => 'fake', 'pair' => 'en-%s']],
            directory: $this->languages,
        );

        runStringsCommand($config, ['language' => 'fr']);

        expect(stringsCommandMessages('log')[1])->toBe('fr (fr_FR): 0 from the theme, 0 from the memory, 0 translated, 2 rejected, 2 untranslated.');
        expect(stringsCommandMessages('warning'))->toBe([
            'fr: kept in the source language: "Bye" was translated as "[%s] Bye", but the placeholders differ.',
            'fr: kept in the source language: "Hello" was translated as "[%s] Hello", but the placeholders differ.',
        ]);
    });

    it('does not call the translator with --from-memory, and writes the file anyway', function () {
        $config = new TranslationConfig(languages: ['fr' => ['locale' => 'fr_FR', 'driver' => 'deepl']], directory: $this->languages);

        runStringsCommand($config, ['from-memory' => '']);

        expect(stringsCommandMessages('warning'))->toBe([]);
        expect(stringsCommandMessages('log')[1])->toBe('fr (fr_FR): 0 from the theme, 0 from the memory, 0 translated, 0 rejected, 2 untranslated.');
        expect(is_file($this->languages . '/themes/test-theme-fr_FR.l10n.php'))->toBeTrue();
    });

    it('warns about a language whose driver fails, and goes on', function () {
        $config = new TranslationConfig(
            languages: ['fr' => ['locale' => 'fr_FR', 'driver' => 'deepl'], 'de' => ['locale' => 'de_DE', 'driver' => 'fake']],
            directory: $this->languages,
        );

        runStringsCommand($config);

        expect(stringsCommandMessages('warning'))->toHaveCount(1);
        expect(stringsCommandMessages('warning')[0])->toStartWith('fr: failed: Unknown driver "deepl"');
        expect(is_file($this->languages . '/themes/test-theme-de_DE.l10n.php'))->toBeTrue();
        expect(stringsCommandMessages('success'))->toBe(['1 translation file written.']);
    });

    it('warns when no file is written', function () {
        $config = new TranslationConfig(languages: ['fr' => ['locale' => 'fr_FR', 'driver' => 'deepl']], directory: $this->languages);

        runStringsCommand($config);

        expect(stringsCommandMessages('warning'))->toHaveCount(2);
        expect(stringsCommandMessages('warning')[1])->toBe('No translation file written.');
        expect(stringsCommandMessages('success'))->toBe([]);
    });

    it('skips a language whose engine is not installed', function () {
        if ((new Bergamot())->unavailableReason('en-fr') === null) {
            $this->markTestSkipped('The engine is installed.');
        }

        $config = new TranslationConfig(languages: ['fr' => ['locale' => 'fr_FR']], directory: $this->languages);

        runStringsCommand($config);

        expect(stringsCommandMessages('warning')[0])->toStartWith('fr: skipped: ');
        expect(stringsCommandMessages('warning')[1])->toBe('No translation file written.');
    });

    it('warns about the files that it cannot read', function () {
        file_put_contents($this->theme . '/broken.twig', '{{ __(');
        $config = new TranslationConfig(languages: ['fr' => ['locale' => 'fr_FR', 'driver' => 'fake']], directory: $this->languages);

        runStringsCommand($config);

        expect(stringsCommandMessages('warning')[0])->toStartWith('Skipped ' . $this->theme . '/broken.twig: ');
        expect(stringsCommandMessages('success'))->toBe(['1 translation file written.']);
    });
});
