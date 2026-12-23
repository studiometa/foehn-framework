<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Exceptions\TranslatorException;
use Studiometa\Foehn\Translate\Format;
use Studiometa\Foehn\Translate\Tests\Support\RecordingTranslator;
use Studiometa\Foehn\Translate\Validation\GuardedTranslation;

describe('GuardedTranslation', function () {
    it('keeps the valid translations with one call', function () {
        $engine = new RecordingTranslator();
        $result = (new GuardedTranslation($engine))->translate(['Hello %s', 'Bye'], 'en', 'fr', Format::Text);

        expect($result['valid'])->toBe(['Hello %s' => '[fr] Hello %s', 'Bye' => '[fr] Bye']);
        expect([$result['rejected'], $result['recovered'], count($engine->calls)])->toBe([[], 0, 1]);
    });

    it('tries again with markers when the engine loses a placeholder, and restores them', function () {
        // The engine drops a raw placeholder but keeps a marker.
        $engine = new RecordingTranslator(static fn(string $text): string => str_replace('%s', '', $text) . '!');
        $result = (new GuardedTranslation($engine))->translate(['See all %s'], 'en', 'fr', Format::Text);

        expect($result['valid'])->toBe(['See all %s' => 'See all %s!']);
        expect($result['recovered'])->toBe(1);
        expect($engine->calls[0][0])->toBe(['See all %s']);
        expect($engine->calls[1][0])->toBe(['See all [[1]]']);
    });

    it('rejects a text that fails twice, with the reason of the second try', function () {
        $engine = new RecordingTranslator(static fn(string $text): string => preg_replace('/%s|\[\[1\]\]/', '', $text));
        $result = (new GuardedTranslation($engine))->translate(['See all %s', 'A'], 'en', 'fr', Format::Text);

        expect($result['valid'])->toBe(['A' => 'A']);
        expect($result['rejected'])->toBe([
            ['source' => 'See all %s', 'translation' => 'See all ', 'reason' => 'a placeholder is lost'],
        ]);
        expect($result['recovered'])->toBe(0);
    });

    it('rejects a text with a marker that the engine changed, or with a tag that it lost', function () {
        $engine = new RecordingTranslator(static fn(string $text): string => str_replace(['%s', '</b>'], ['', ''], $text));
        $result = (new GuardedTranslation($engine))->translate(['A %s <b>x</b>'], 'en', 'fr', Format::Html);

        expect($result['valid'])->toBe([]);
        expect($result['rejected'][0]['source'])->toBe('A %s <b>x</b>');
    });

    it('never gives the engine a piece with a tag that is not closed', function () {
        $engine = new RecordingTranslator(static fn(string $text): string => str_contains($text, "\n") ? strip_tags($text) : $text);
        (new GuardedTranslation($engine))->translate(["<p><em>Start\nend</em></p>\n<p>Whole</p>"], 'en', 'fr', Format::Html);

        expect($engine->calls[1][0])->toBe(['Whole']);
    });

    it('gives the engine the character of an entity, not the entity', function () {
        $engine = new RecordingTranslator();
        (new GuardedTranslation($engine))->translate(['See&thinsp;all &amp; more'], 'en', 'fr', Format::Html);

        expect($engine->calls[0][0])->toBe(["See\u{2009}all &amp; more"]);
    });

    it('translates a rejected HTML text line by line', function () {
        // The engine loses a tag when a text has more than one line, and always for one of the lines.
        $engine = new RecordingTranslator(static fn(string $text): string => str_contains($text, "\n") || str_contains($text, 'bad')
            ? strip_tags($text) . '</x>'
            : '[fr] ' . $text);
        $source = "<p>One</p>\n<p><b>bad</b></p>\n<ul>\n<li>Two</li>\n</ul>";
        $result = (new GuardedTranslation($engine))->translate([$source], 'en', 'fr', Format::Html);

        expect($result['valid'])->toBe([$source => "<p>[fr] One</p>\n<p><b>bad</b></p>\n<ul>\n<li>[fr] Two</li>\n</ul>"]);
        expect(array_column($result['rejected'], 'source'))->toBe(['<b>bad</b>']);
    });

    it('translates a rejected HTML text without the spans of a paste', function () {
        // The engine loses a tag when a span cuts a word.
        $engine = new RecordingTranslator(static fn(string $text): string => str_contains($text, 'data-x') || str_contains($text, 'font-size')
            ? strip_tags($text)
            : '[fr] ' . $text);
        $source = '<span data-x>H</span>ello <span style="font-size: 1rem;">there <span class="a">friend</span></span>';
        $result = (new GuardedTranslation($engine))->translate([$source], 'en', 'fr', Format::Html);

        expect($result['valid'])->toBe([$source => '[fr] Hello there <span class="a">friend</span>']);
        expect([$result['rejected'], $result['recovered']])->toBe([[], 1]);
    });

    it('does not try again a text that has no placeholder', function () {
        $engine = new RecordingTranslator(static fn(string $text): string => str_replace('</b>', '', $text));
        $result = (new GuardedTranslation($engine))->translate(['A <b>x</b>'], 'en', 'fr', Format::Html);

        expect($result['rejected'])->toBe([
            ['source' => 'A <b>x</b>', 'translation' => 'A <b>x', 'reason' => 'the HTML tags differ'],
        ]);
        expect($engine->calls)->toHaveCount(1);
    });

    it('sends a sample number in place of the placeholder, and puts the placeholder back', function () {
        $engine = new RecordingTranslator(static fn(string $text): string => str_replace(['minute', 'read'], ['minute', 'de lecture'], $text));
        $result = (new GuardedTranslation($engine))->translate(
            ['%d minute read', '%d minutes read', 'Plain'],
            'en',
            'fr',
            Format::Text,
            ['%d minute read' => 1, '%d minutes read' => 2, 'Plain' => 1],
        );

        expect($engine->calls[0][0])->toBe(['1 minute read', '2 minutes read', 'Plain']);
        expect($result['valid'])->toBe([
            '%d minute read' => '%d minute de lecture',
            '%d minutes read' => '%d minutes de lecture',
            'Plain' => 'Plain',
        ]);
    });

    it('tries again with markers when the number of the sample is lost', function () {
        $engine = new RecordingTranslator(static fn(string $text): string => str_contains($text, '[[') ? $text : 'des minutes');
        $result = (new GuardedTranslation($engine))->translate(['%d minutes'], 'en', 'fr', Format::Text, ['%d minutes' => 2]);

        expect($result['valid'])->toBe(['%d minutes' => '%d minutes']);
        expect($result['recovered'])->toBe(1);
    });

    it('fails when the translator gives another number of translations', function () {
        $engine = new RecordingTranslator(static fn(string $text): string => $text);
        $short = new class implements \Studiometa\Foehn\Translate\Contracts\Translator {
            public function translate(array $texts, string $from, string $to, Format $format): array
            {
                return [];
            }

            public function name(): string
            {
                return 'short';
            }

            public function version(): string
            {
                return '1';
            }
        };

        expect(fn() => (new GuardedTranslation($short))->translate(['A'], 'en', 'fr', Format::Text))->toThrow(
            TranslatorException::class,
            'The translator gave 0 translations for 1 texts.',
        );
        expect($engine->calls)->toBe([]);
    });

    it('hides {name}, %s and %1$s from the engine from the first try, and puts them back', function () {
        // The engine translates what it sees: a word of a placeholder would not survive.
        $engine = new RecordingTranslator(static fn(string $text): string => str_replace('Hello', 'Bonjour', $text));
        $sources = ['Hello {name}, you have %d posts', 'Hello %1$s and %2$s'];
        $result = (new GuardedTranslation($engine, protectFirst: true))->translate($sources, 'en', 'fr', Format::Text);

        expect($engine->calls)->toHaveCount(1);
        expect($engine->calls[0][0])->toBe(['Hello [[1]], you have [[2]] posts', 'Hello [[1]] and [[2]]']);
        expect($result['valid'])->toBe([
            'Hello {name}, you have %d posts' => 'Bonjour {name}, you have %d posts',
            'Hello %1$s and %2$s' => 'Bonjour %1$s and %2$s',
        ]);
        expect([$result['rejected'], $result['recovered']])->toBe([[], 0]);
    });

    it('rejects a text that lost a marker, with no second try that would be the same', function () {
        $engine = new RecordingTranslator(static fn(string $text): string => str_replace('[[1]]', '', $text));
        $result = (new GuardedTranslation($engine, protectFirst: true))->translate(['Hi {name}', 'Plain'], 'en', 'fr', Format::Text);

        expect($result['valid'])->toBe(['Plain' => 'Plain']);
        expect($result['rejected'])->toBe([['source' => 'Hi {name}', 'translation' => 'Hi ', 'reason' => 'a placeholder is lost']]);
        expect($engine->calls)->toHaveCount(1);
    });

    it('rejects a text with a {name} that the engine changed, when the text has a marker already', function () {
        $engine = new RecordingTranslator(static fn(string $text): string => str_replace('{name}', '{nom}', $text));
        $result = (new GuardedTranslation($engine, protectFirst: true))->translate(['Hi {name} [[1]]'], 'en', 'fr', Format::Text);

        expect($result['valid'])->toBe([]);
        expect($result['rejected'][0]['reason'])->toBe('the placeholders differ');
    });
});
