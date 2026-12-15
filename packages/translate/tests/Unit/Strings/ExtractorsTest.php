<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Strings\ExtractedString;
use Studiometa\Foehn\Translate\Strings\PhpExtractor;
use Studiometa\Foehn\Translate\Strings\ThemeStrings;
use Studiometa\Foehn\Translate\Strings\TwigExtractor;

/**
 * @param list<ExtractedString> $strings
 *
 * @return list<array{string, string|null, string|null}>
 */
function extractedTuples(array $strings): array
{
    return array_map(static fn(ExtractedString $s): array => [$s->singular, $s->plural, $s->context], $strings);
}

describe('PhpExtractor', function () {
    it('finds the strings of the translation functions for the text domain', function () {
        $code = <<<'PHP'
            <?php
            $a = __('Hello', 'theme');
            _e("Double \"quoted\"\n", 'theme');
            $b = esc_html__('Escaped', 'theme');
            $c = _x('Post', 'noun', 'theme');
            $d = _n('%d item', '%d items', $count, 'theme');
            $e = _nx('%d post', '%d posts', $count, 'blog', 'theme');
            $f = __('Joined ' . 'in two', 'theme');
            $g = __('It\'s', 'theme');
            PHP;

        expect(extractedTuples((new PhpExtractor())->extract($code, 'theme')))->toBe([
            ['Hello', null, null],
            ["Double \"quoted\"\n", null, null],
            ['Escaped', null, null],
            ['Post', null, 'noun'],
            ['%d item', '%d items', null],
            ['%d post', '%d posts', 'blog'],
            ['Joined in two', null, null],
            ["It's", null, null],
        ]);
    });

    it('skips other domains, variables, methods and comments', function () {
        $code = <<<'PHP'
            <?php
            __('Other domain', 'plugin');
            __('No domain');
            __($variable, 'theme');
            __("Interpolated $variable", 'theme');
            __('Domain in a variable', $domain);
            $object->__('Method', 'theme');
            Foo::__('Static', 'theme');
            function __($x, $y) {}
            // __('Comment', 'theme');
            /* __('Block comment', 'theme'); */
            \__('Kept', 'theme');
            PHP;

        expect(extractedTuples((new PhpExtractor())->extract($code, 'theme')))->toBe([['Kept', null, null]]);
    });

    it('finds a call inside the arguments of another call', function () {
        $code = "<?php \\sprintf(__('Outer %s', 'theme'), __('Inner', 'theme'));";

        expect(extractedTuples((new PhpExtractor())->extract($code, 'theme')))->toBe([
            ['Outer %s', null, null],
            ['Inner', null, null],
        ]);
    });
});

describe('TwigExtractor', function () {
    it('finds the strings of the translation functions in prints and statements', function () {
        $template = <<<'TWIG'
            {# {{ __('In a comment', 'theme') }} #}
            <p>{{ __('Hello %1$s', 'theme')|format(name) }}</p>
            {% set label = _x('Post', 'noun', 'theme') %}
            {{ _n('%d result', '%d results', count, 'theme')|format(count) }}
            {{ __('Joined ' ~ 'in two', 'theme') }}
            {{ wp_block('heading', {level: 2}, '<h2>' ~ __('Nested', 'theme') ~ '</h2>') }}
            {{ __('Other', 'plugin') }}
            {{ __(variable, 'theme') }}
            {{ post.__('Attribute', 'theme') }}
            TWIG;

        expect(extractedTuples((new TwigExtractor())->extract($template, 'theme')))->toBe([
            ['Hello %1$s', null, null],
            ['Post', null, 'noun'],
            ['%d result', '%d results', null],
            ['Joined in two', null, null],
            ['Nested', null, null],
        ]);
    });

    it('does not need the functions, filters and tags that the theme defines', function () {
        $template = "{% unknown_tag foo %}{{ made_up_function(1)|made_up_filter }}{{ __('Still found', 'theme') }}";

        expect(extractedTuples((new TwigExtractor())->extract($template, 'theme')))->toBe([['Still found', null, null]]);
    });
});

describe('ThemeStrings', function () {
    beforeEach(function () {
        $this->directory = translateTempDirectory();
    });

    afterEach(function () {
        translateRemoveDirectory($this->directory);
    });

    it('reads the PHP and Twig files, and not the folders that hold no string of the theme', function () {
        foreach (['app', 'templates', 'vendor/pkg', 'node_modules/x', 'dist', 'assets', 'languages'] as $folder) {
            mkdir($this->directory . '/' . $folder, 0o777, true);
        }

        file_put_contents($this->directory . '/app/Hooks.php', "<?php __('From PHP', 'theme'); _n('%d cat', '%d cats', 2, 'theme');");
        file_put_contents($this->directory . '/templates/page.twig', "{{ __('From Twig', 'theme') }}{{ _n('%d cat', '%d cats', 2, 'theme') }}{{ _x('Cat', 'animal', 'theme') }}");
        file_put_contents($this->directory . '/templates/plain.txt', "__('In a text file', 'theme')");

        foreach (['vendor/pkg', 'node_modules/x', 'dist', 'assets', 'languages'] as $folder) {
            file_put_contents($this->directory . '/' . $folder . '/skipped.php', "<?php __('Skipped', 'theme');");
        }

        $strings = (new ThemeStrings())->extract($this->directory, 'theme');

        expect(array_keys($strings))->toBe(['%d cat', 'From PHP', 'From Twig', "animal\4Cat"]);
        expect($strings['%d cat']->plural)->toBe('%d cats');
        expect($strings["animal\4Cat"]->singular)->toBe('Cat');
        expect($strings["animal\4Cat"]->context)->toBe('animal');
    });

    it('reports a template that it cannot read, and goes on', function () {
        file_put_contents($this->directory . '/broken.twig', "{{ __('Never closed', 'theme') ");
        file_put_contents($this->directory . '/good.twig', "{{ __('Good', 'theme') }}");

        $extractor = new ThemeStrings();

        expect(array_keys($extractor->extract($this->directory, 'theme')))->toBe(['Good']);
        expect($extractor->problems)->toHaveCount(1);
        expect($extractor->problems[0])->toContain('broken.twig');
    });

    it('gives nothing for a directory that does not exist', function () {
        expect((new ThemeStrings())->extract($this->directory . '/missing', 'theme'))->toBe([]);
    });
});
