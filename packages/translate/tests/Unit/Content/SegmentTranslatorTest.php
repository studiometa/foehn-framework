<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Content\SegmentTranslator;
use Studiometa\Foehn\Translate\Exceptions\IncompleteException;
use Studiometa\Foehn\Translate\Format;
use Studiometa\Foehn\Translate\Memory\KeptInSource;
use Studiometa\Foehn\Translate\Memory\TranslationMemory;
use Studiometa\Foehn\Translate\Run\Budget;
use Studiometa\Foehn\Translate\Tests\Support\RecordingTranslator;

beforeEach(function () {
    $this->directory = translateTempDirectory();
    $this->memory = new TranslationMemory($this->directory);
    $this->language = new TargetLanguage('fr', 'fr_FR', 'en-fr', 'fake');
});

afterEach(function () {
    $GLOBALS['wp_stub_filters'] = [];
    translateRemoveDirectory($this->directory);
});

describe('SegmentTranslator', function () {
    it('applies the foehn/translate/text filter to the translations, and to the memory', function () {
        add_filter('foehn/translate/text', static fn(string $text, string $language): string => $language . ':' . strtr($text, [' !' => "\u{202F}!", ' ?' => "\u{202F}?"]), 10, 2);
        $this->memory->put('en', 'fr', Format::Text, 'Known', 'Connu !', 'fake', '1');
        $engine = new RecordingTranslator(static fn(string $text): string => $text . ' : ok ?');
        $found = new SegmentTranslator($this->memory, $engine, $this->language, Budget::unlimited())->translate([
            [Format::Text, 'Known'],
            [Format::Html, 'New'],
        ]);

        expect($found['text']['Known'])->toBe("fr:Connu\u{202F}!");
        expect($found['html']['New'])->toBe("fr:New : ok\u{202F}?");
    });

    it('keeps the translations as they are when no callback uses the filter', function () {
        $found = new SegmentTranslator($this->memory, new RecordingTranslator(static fn(string $t): string => $t . ' !'), $this->language, Budget::unlimited())->translate([[Format::Text, 'A']]);

        expect($found['text']['A'])->toBe('A !');
    });

    it('keeps a color code, a URL and an email address, even against the memory', function () {
        $this->memory->put('en', 'fr', Format::Text, '#1A2B3C', '#A2B3C', 'fake', '1');
        $engine = new RecordingTranslator();
        $found = new SegmentTranslator($this->memory, $engine, $this->language, Budget::unlimited())->translate([
            [Format::Text, '#1A2B3C'],
            [Format::Text, 'https://example.com/a-page'],
            [Format::Text, 'hello@example.com'],
            [Format::Text, '#1 film'],
        ]);

        expect($found['text']['#1A2B3C'])->toBe('#1A2B3C');
        expect($found['text']['https://example.com/a-page'])->toBe('https://example.com/a-page');
        expect($found['text']['hello@example.com'])->toBe('hello@example.com');
        expect($found['text']['#1 film'])->toBe('[fr] #1 film');
    });

    it('translates what the memory does not have, in batches, and remembers it', function () {
        $this->memory->put('en', 'fr', Format::Text, 'Known', 'Connu', 'fake', '1');
        $engine = new RecordingTranslator();
        $segments = new SegmentTranslator($this->memory, $engine, $this->language, Budget::unlimited(), batchSize: 2);

        $found = $segments->translate([
            [Format::Text, 'Known'],
            [Format::Text, 'One'],
            [Format::Text, 'Two'],
            [Format::Text, 'Two'],
            [Format::Text, 'Three'],
            [Format::Html, '<p>Four</p>'],
        ]);

        expect($found['text'])->toBe(['Known' => 'Connu', 'One' => '[fr] One', 'Two' => '[fr] Two', 'Three' => '[fr] Three']);
        expect($found['html'])->toBe(['<p>Four</p>' => '[fr] <p>Four</p>']);
        expect($engine->calls)->toHaveCount(3);
        expect($engine->calls[0][0])->toBe(['One', 'Two']);
        expect($this->memory->get('en', 'fr', Format::Text, 'Three'))->toBe('[fr] Three');
    });

    it('does not call the translator when the memory has everything', function () {
        $this->memory->put('en', 'fr', Format::Text, 'Known', 'Connu', 'fake', '1');
        $engine = new RecordingTranslator();

        $found = new SegmentTranslator($this->memory, $engine, $this->language, Budget::spent())->translate([
            [Format::Text, 'Known'],
        ]);

        expect($found['text'])->toBe(['Known' => 'Connu']);
        expect($engine->calls)->toBe([]);
    });

    it('tries again with markers a translation that lost a placeholder, and keeps the recovered one', function () {
        $engine = new RecordingTranslator(static fn(string $text): string => str_replace('%s', '', $text) . ' !');
        $segments = new SegmentTranslator($this->memory, $engine, $this->language, Budget::unlimited());

        $found = $segments->translate([[Format::Text, 'See all %s']]);

        expect($found['text']['See all %s'])->toBe('See all %s !');
        expect($segments->rejected)->toBe(0);
        expect($this->memory->get('en', 'fr', Format::Text, 'See all %s'))->toBe('See all %s !');
    });

    it('rejects a translation that changes the placeholders or the tags, and does not remember it', function () {
        $engine = new RecordingTranslator(static fn(string $text): string => str_contains($text, '%s') ? 'sans' : 'ok');
        $segments = new SegmentTranslator($this->memory, $engine, $this->language, Budget::unlimited());

        $found = $segments->translate([[Format::Text, 'By %s'], [Format::Text, 'Fine']]);

        expect($found['text'])->toBe(['Fine' => 'ok']);
        expect($segments->rejected)->toBe(1);
        expect($this->memory->get('en', 'fr', Format::Text, 'By %s'))->toBeNull();
    });

    it('lists the rejected segments, and keeps them for the status command', function () {
        $engine = new RecordingTranslator(static fn(string $text): string => str_contains($text, '<p>') ? $text : (str_contains($text, '[[') ? 'sans' : 'ok'));
        $kept = new KeptInSource($this->directory);
        $segments = new SegmentTranslator($this->memory, $engine, $this->language, Budget::unlimited(), kept: $kept);

        $segments->translate([[Format::Text, 'Hello {name}'], [Format::Html, '<p>Fine</p>']]);

        expect($segments->keptInSource)->toBe([
            ['source' => 'Hello {name}', 'translation' => 'sans', 'reason' => 'a placeholder is lost'],
        ]);
        expect($kept->pending($this->memory, 'en', 'fr'))->toBe($segments->keptInSource);
    });

    it('keeps a {name} placeholder out of the engine, and puts it back', function () {
        $engine = new RecordingTranslator(static fn(string $text): string => str_replace('Hello', 'Bonjour', $text));
        $segments = new SegmentTranslator($this->memory, $engine, $this->language, Budget::unlimited());

        $found = $segments->translate([[Format::Text, 'Hello {name}, you have %1$s posts']]);

        expect($engine->calls[0][0])->toBe(['Hello [[1]], you have [[2]] posts']);
        expect($found['text']['Hello {name}, you have %1$s posts'])->toBe('Bonjour {name}, you have %1$s posts');
        expect($segments->keptInSource)->toBe([]);
    });

    it('is incomplete when the budget is spent', function () {
        $segments = new SegmentTranslator($this->memory, new RecordingTranslator(), $this->language, Budget::spent());

        expect(fn() => $segments->translate([[Format::Text, 'One']]))->toThrow(IncompleteException::class, 'time budget');
    });

    it('is incomplete with no translator and a text that the memory lacks', function () {
        $segments = new SegmentTranslator($this->memory, null, $this->language, Budget::unlimited());

        expect(fn() => $segments->translate([[Format::Text, 'One']]))->toThrow(IncompleteException::class);
    });
});
