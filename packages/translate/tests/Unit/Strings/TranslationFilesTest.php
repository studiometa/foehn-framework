<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\PhpFile;
use Studiometa\Foehn\Translate\Strings\L10nFile;
use Studiometa\Foehn\Translate\Strings\PluralForms;
use Studiometa\Foehn\Translate\Strings\ShippedTranslations;

beforeEach(function () {
    $this->directory = translateTempDirectory();
});

afterEach(function () {
    translateRemoveDirectory($this->directory);
});

describe('ShippedTranslations', function () {
    it('reads a .mo file: headers, contexts and plural forms', function () {
        file_put_contents($this->directory . '/fr_FR.mo', translateMoFile([
            'Hello' => 'Bonjour',
            "noun\4Post" => 'Article',
            "%d cat\0%d cats" => "%d chat\0%d chats",
            'Untranslated' => '',
        ]));

        $shipped = (new ShippedTranslations())->read($this->directory, 'theme', 'fr_FR');

        expect($shipped['headers'])->toBe(['language' => 'fr_FR', 'plural-forms' => 'nplurals=2; plural=(n > 1);']);
        expect($shipped['entries'])->toEqual([
            "noun\4Post" => 'Article',
            '%d cat' => "%d chat\0%d chats",
            'Hello' => 'Bonjour',
        ]);
    });

    it('reads a big endian .mo file too', function () {
        file_put_contents($this->directory . '/fr_FR.mo', translateMoFile(['Hello' => 'Bonjour'], bigEndian: true));

        expect((new ShippedTranslations())->read($this->directory, 'theme', 'fr_FR')['entries'])->toBe(['Hello' => 'Bonjour']);
    });

    it('prefers the file named with the domain, and .l10n.php over .mo', function () {
        file_put_contents($this->directory . '/fr_FR.mo', translateMoFile(['Hello' => 'From the locale file']));
        file_put_contents($this->directory . '/theme-fr_FR.mo', translateMoFile(['Hello' => 'From the domain file']));

        expect((new ShippedTranslations())->read($this->directory, 'theme', 'fr_FR')['entries'])->toBe(['Hello' => 'From the domain file']);

        PhpFile::write($this->directory . '/fr_FR.l10n.php', ['language' => 'fr_FR', 'messages' => ['Hello' => 'From PHP', 'Empty' => '']]);

        $shipped = (new ShippedTranslations())->read($this->directory, 'theme', 'fr_FR');

        expect($shipped['entries'])->toBe(['Hello' => 'From PHP']);
        expect($shipped['headers'])->toBe(['language' => 'fr_FR']);
    });

    it('gives nothing when no file exists or the file is not a .mo file', function () {
        expect((new ShippedTranslations())->read($this->directory, 'theme', 'fr_FR'))->toBe(['headers' => [], 'entries' => []]);

        file_put_contents($this->directory . '/fr_FR.mo', 'not a mo file, but long enough to be read as one by mistake');

        expect((new ShippedTranslations())->read($this->directory, 'theme', 'fr_FR'))->toBe(['headers' => [], 'entries' => []]);
    });
});

describe('L10nFile', function () {
    it('writes the file that WordPress reads, and reads back what it wrote', function () {
        $messages = [
            'Hello' => 'Bonjour',
            "noun\4Post" => 'Article',
            '%d cat' => "%d chat\0%d chats",
            "It's a \"test\"" => "C'est un « test »",
        ];
        $headers = ['language' => 'fr_FR', 'plural-forms' => 'nplurals=2; plural=(n > 1);'];

        L10nFile::write($this->directory . '/themes/theme-fr_FR.l10n.php', $headers, $messages);

        $data = include $this->directory . '/themes/theme-fr_FR.l10n.php';

        expect($data)->toBe([...$headers, 'messages' => $messages]);
        expect(glob($this->directory . '/themes/*.tmp'))->toBe([]);
    });

    it('is a file that WP_Translation_File_PHP loads', function () {
        $core = getenv('WP_CORE_DIR') ?: dirname(__DIR__, 5) . '/starter/web/wp';

        if (!class_exists('WP_Translation_File') && is_file($core . '/wp-includes/l10n/class-wp-translation-file.php')) {
            require_once $core . '/wp-includes/l10n/class-wp-translation-file.php';
            require_once $core . '/wp-includes/l10n/class-wp-translation-file-php.php';
        }

        if (!class_exists('WP_Translation_File_PHP')) {
            $this->markTestSkipped('The WordPress core files are not installed: set WP_CORE_DIR to its directory.');
        }

        $path = $this->directory . '/theme-fr_FR.l10n.php';
        L10nFile::write($path, ['language' => 'fr_FR', 'plural-forms' => 'nplurals=2; plural=(n > 1);'], [
            'Hello' => 'Bonjour',
            "noun\4Post" => 'Article',
            '%d cat' => "%d chat\0%d chats",
        ]);

        $file = WP_Translation_File::create($path);

        expect($file->error())->toBeNull();
        expect($file->entries())->toBe(['Hello' => 'Bonjour', "noun\4Post" => 'Article', '%d cat' => "%d chat\0%d chats"]);
        expect($file->headers()['language'])->toBe('fr_FR');
        expect($file->translate('Hello'))->toBe('Bonjour');
        expect($file->headers()['plural-forms'])->toBe('nplurals=2; plural=(n > 1);');
    });

    it('deletes the translation_files entry of the object cache, under the key WordPress reads', function () {
        wp_stub_reset();

        L10nFile::forget('/srv/languages/themes');

        expect($GLOBALS['wp_stub_calls'])->toBe([
            ['function' => 'wp_cache_delete', 'args' => ['key' => md5('/srv/languages/themes/'), 'group' => 'translation_files']],
        ]);
    });
});

describe('PluralForms', function () {
    it('gives the header of a locale and the number of forms', function () {
        expect(PluralForms::forLocale('fr_FR'))->toBe('nplurals=2; plural=(n > 1);');
        expect(PluralForms::forLocale('de_DE'))->toBe('nplurals=2; plural=n != 1;');
        expect(PluralForms::forLocale('ja'))->toBe('nplurals=1; plural=0;');
        expect(PluralForms::count('nplurals=3; plural=(n==1 ? 0 : 1);'))->toBe(3);
        expect(PluralForms::count('Plural-Forms: nplurals=1; plural=0;'))->toBe(1);
        expect(PluralForms::count(''))->toBe(2);
    });
});
