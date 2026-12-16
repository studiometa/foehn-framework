<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Strings\ExtractedString;
use Studiometa\Foehn\Translate\Strings\GettextCall;
use Studiometa\Foehn\Translate\Strings\PhpExtractor;
use Studiometa\Foehn\Translate\Strings\ShippedTranslations;
use Studiometa\Foehn\Translate\Strings\ThemeStrings;
use Studiometa\Foehn\Translate\Strings\TwigExtractor;
use Studiometa\Foehn\Translate\PhpFile;

/**
 * @param list<ExtractedString> $strings
 *
 * @return list<string>
 */
function extractedSingulars(array $strings): array
{
    return array_map(static fn(ExtractedString $string): string => $string->singular, $strings);
}

describe('GettextCall edge cases', function () {
    it('ignores a function that it does not know', function () {
        expect(GettextCall::string('printf', ['Hello', 'theme'], 'theme'))->toBeNull();
    });

    it('ignores a plural call without a plural text, and a context call without a context', function () {
        expect(GettextCall::string('_n', ['%d cat', null, 2, 'theme'], 'theme'))->toBeNull();
        expect(GettextCall::string('_x', ['Cat', null, 'theme'], 'theme'))->toBeNull();
        expect(GettextCall::string('_nx', ['%d cat', '%d cats', 2, null, 'theme'], 'theme'))->toBeNull();
    });
});

describe('PhpExtractor edge cases', function () {
    it('reads a call with nested calls, arrays and an interpolated argument', function () {
        $code = <<<'PHP'
            <?php
            __('One', 'theme', foo(1, 2));
            _x('Two', strtolower('A'), 'theme');
            _n('Three', 'Threes', count([1, 2]), 'theme');
            __("Interpolated {$value}", 'theme');
            PHP;

        expect(extractedSingulars((new PhpExtractor())->extract($code, 'theme')))->toBe(['One', 'Three']);
    });

    it('ignores an argument that is not made of strings joined with dots', function () {
        $code = "<?php __('A' + 'B', 'theme');";

        expect(extractedSingulars((new PhpExtractor())->extract($code, 'theme')))->toBe([]);
    });
});

describe('TwigExtractor edge cases', function () {
    it('reads a call with nested calls and arrays', function () {
        $template = "{{ __('One', 'theme', foo(1, [2, 3])) }}{{ _n('Two', 'Twos', {a: 1}|length, 'theme') }}";

        expect(extractedSingulars((new TwigExtractor())->extract($template, 'theme')))->toBe(['One', 'Two']);
    });

    it('reads the plural filter of a theme, with the text domain of the theme', function () {
        $template = "{{ n|plural('%d series', '%d series') }}{{ plural('%d no', '%d nos') }}{{ n|plural('%d one') }}{{ n|plural(a, b) }}{{ n.plural('%d dot', '%d dots') }}{{ n|plural }}";

        $strings = (new TwigExtractor())->extract($template, 'theme');

        expect(array_map(static fn(ExtractedString $s): array => [$s->singular, $s->plural], $strings))->toBe([['%d series', '%d series']]);
        expect((new TwigExtractor())->extract("{{ plural('%d no', '%d nos') }}", 'theme'))->toBe([]);
    });

    it('ignores a function name that is not called, and an argument that is not joined with the tilde', function () {
        $template = "{% set f = __ %}{{ __('A' ~ 'B', 'theme') }}{{ __('C' + 'D', 'theme') }}";

        expect(extractedSingulars((new TwigExtractor())->extract($template, 'theme')))->toBe(['AB']);
    });
});

describe('ThemeStrings edge cases', function () {
    beforeEach(function () {
        $this->directory = translateTempDirectory();
    });

    afterEach(function () {
        translateRemoveDirectory($this->directory);
    });

    it('keeps the first string of a key, and the plural form when a later one has it', function () {
        file_put_contents($this->directory . '/a.php', "<?php __('Cat', 'theme'); __('Cat', 'theme'); _n('Dog', 'Dogs', 1, 'theme');");
        file_put_contents($this->directory . '/b.php', "<?php _n('Cat', 'Cats', 1, 'theme'); __('Dog', 'theme');");

        $strings = (new ThemeStrings())->extract($this->directory, 'theme');

        expect(array_map(static fn(ExtractedString $s): ?string => $s->plural, $strings))->toBe([
            $strings['Cat']->key() => 'Cats',
            $strings['Dog']->key() => 'Dogs',
        ]);
    });

    it('goes on when a file cannot be read', function () {
        file_put_contents($this->directory . '/a.php', "<?php __('Readable', 'theme');");
        file_put_contents($this->directory . '/b.php', "<?php __('Locked', 'theme');");
        chmod($this->directory . '/b.php', 0o000);

        $strings = quietly(fn() => (new ThemeStrings())->extract($this->directory, 'theme'));

        chmod($this->directory . '/b.php', 0o644);

        expect(array_map(static fn(ExtractedString $s): string => $s->singular, array_values($strings)))
            ->toContain('Readable');
    });
});

describe('ShippedTranslations edge cases', function () {
    beforeEach(function () {
        $this->directory = translateTempDirectory();
    });

    afterEach(function () {
        translateRemoveDirectory($this->directory);
    });

    it('drops the headers of a .l10n.php file that are not strings', function () {
        PhpFile::write($this->directory . '/theme-fr_FR.l10n.php', ['language' => 'fr_FR', 'x-extra' => 5, 'messages' => ['Hello' => 'Bonjour']]);

        $shipped = (new ShippedTranslations())->read($this->directory, 'theme', 'fr_FR');

        expect($shipped['headers'])->toBe(['language' => 'fr_FR']);
        expect($shipped['entries'])->toBe(['Hello' => 'Bonjour']);
    });

    it('reads nothing from bytes that are too short, or from a revision that it does not know', function () {
        $shipped = new ShippedTranslations();
        $empty = ['headers' => [], 'entries' => []];
        $revision = translateMoFile(['Hello' => 'Bonjour']);
        $revision = substr_replace($revision, pack('V', 1), 4, 4);

        expect($shipped->fromMo('too short'))->toBe($empty);
        expect($shipped->fromMo($revision))->toBe($empty);
    });
});
