<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Config\TranslationConfig;
use Studiometa\Foehn\Translate\Content\Harvest;
use Studiometa\Foehn\Translate\Format;
use Studiometa\Foehn\Translate\Memory\TranslationMemory;

beforeEach(function () {
    $this->directory = translateTempDirectory();
    $this->memory = new TranslationMemory($this->directory);
    $this->harvest = new Harvest($this->memory, 'en', 'de');
    $this->entry = fn(Format $format, string $source): ?array => $this->memory->getEntries('en', 'de', $format, [$source])[$source] ?? null;
});

afterEach(function () {
    translateRemoveDirectory($this->directory);
});

describe('Harvest', function () {
    it('stores the pairs whose translation is not the one of the memory, as human entries', function () {
        $this->memory->putMany('en', 'de', Format::Text, ['Commission' => 'Provision', 'Same' => 'Gleich'], 'fake', '1');

        $stored = $this->harvest->learn(
            'field',
            [[Format::Text, 'Commission'], [Format::Text, 'Same'], [Format::Text, 'New']],
            [[Format::Text, 'Auftragsarbeit'], [Format::Text, 'Gleich'], [Format::Text, 'Neu']],
        );

        expect($stored)->toBe(2);
        expect($this->harvest->learned)->toBe(2);
        expect(($this->entry)(Format::Text, 'Commission'))->toBe(['Auftragsarbeit', 'human']);
        expect(($this->entry)(Format::Text, 'Same'))->toBe(['Gleich', 'fake']);
        expect(($this->entry)(Format::Text, 'New'))->toBe(['Neu', 'human']);
    });

    it('learns nothing when the structures differ, and says which field', function (array $source, array $translation) {
        expect($this->harvest->learn('post 3 content', $source, $translation))->toBe(0);
        expect($this->harvest->unaligned)->toBe(['post 3 content']);
        expect(($this->entry)(Format::Text, 'One'))->toBeNull();
    })->with([
        'a segment more' => [[[Format::Text, 'One']], [[Format::Text, 'Eins'], [Format::Text, 'Zwei']]],
        'a segment less' => [[[Format::Text, 'One'], [Format::Text, 'Two']], [[Format::Text, 'Eins']]],
        'another format' => [[[Format::Text, 'One']], [[Format::Html, 'Eins']]],
    ]);

    it('has nothing to say about a field with no segment', function () {
        expect($this->harvest->learn('field', [], []))->toBe(0);
        expect($this->harvest->unaligned)->toBe([]);
    });

    it('does not learn a text that stayed in the source language, or an empty translation', function () {
        $stored = $this->harvest->learn('field', [[Format::Text, 'Logo'], [Format::Text, 'Empty']], [[Format::Text, 'Logo'], [Format::Text, '']]);

        expect($stored)->toBe(0);
        expect(($this->entry)(Format::Text, 'Logo'))->toBeNull();
        expect(($this->entry)(Format::Text, 'Empty'))->toBeNull();
    });

    it('learns that a person kept the source text, when the memory had another one', function () {
        $this->memory->put('en', 'de', Format::Text, 'Logo', 'Emblem', 'fake', '1');

        expect($this->harvest->learn('field', [[Format::Text, 'Logo']], [[Format::Text, 'Logo']]))->toBe(1);
        expect(($this->entry)(Format::Text, 'Logo'))->toBe(['Logo', 'human']);
    });

    it('compares HTML with the form of the source, so a machine text is not an edit', function () {
        $source = "\n<p>Hello<br/>there</p>\n";
        $this->memory->put('en', 'de', Format::Html, $source, '<p>Hallo<br>da</p>', 'fake', '1');

        $same = $this->harvest->learn('field', [[Format::Html, $source]], [[Format::Html, "\n<p>Hallo<br/>da</p>\n"]]);
        $edit = $this->harvest->learn('field', [[Format::Html, $source]], [[Format::Html, "\n<p>Hallo<br/>dort</p>\n"]]);

        expect($same)->toBe(0);
        expect($edit)->toBe(1);
        expect(($this->entry)(Format::Html, $source))->toBe(['<p>Hallo<br/>dort</p>', 'human']);
    });

    it('compares the translation with the text that the foehn/translate/text filter gives', function () {
        add_filter('foehn/translate/text', static fn(string $text, string $language): string => $language === 'fr' ? str_replace(' ?', "\u{202F}?", $text) : $text, 10, 2);
        $harvest = new Harvest($this->memory, 'en', 'fr');
        $this->memory->put('en', 'fr', Format::Text, 'Ready?', 'Prêt ?', 'fake', '1');
        $this->memory->put('en', 'fr', Format::Html, '<p>Ready?</p>', '<p>Prêt ?</p>', 'fake', '1');

        expect($harvest->learn('field', [[Format::Text, 'Ready?']], [[Format::Text, "Prêt\u{202F}?"]]))->toBe(0);
        expect($harvest->learn('field', [[Format::Html, '<p>Ready?</p>']], [[Format::Html, "<p>Prêt\u{202F}?</p>"]]))->toBe(0);
        $GLOBALS['wp_stub_filters'] = [];
    });

    it('stores the machine segments that a person approved, once', function () {
        $this->memory->put('en', 'de', Format::Text, 'Hello', 'Hallo', 'fake', '1');
        $pair = [[[Format::Text, 'Hello'], [Format::Text, 'Unknown']], [[Format::Text, 'Hallo'], [Format::Text, 'Unbekannt']]];

        expect($this->harvest->learn('field', $pair[0], $pair[1], true))->toBe(2);
        expect(($this->entry)(Format::Text, 'Hello'))->toBe(['Hallo', 'human']);

        // The entries of a person are already human: nothing changes the second time.
        expect($this->harvest->learn('field', $pair[0], $pair[1], true))->toBe(0);
        expect($this->harvest->learned)->toBe(2);
    });

    it('replaces a human entry by a newer edit', function () {
        $this->harvest->learn('field', [[Format::Text, 'Hello']], [[Format::Text, 'Hallo']]);
        $this->harvest->learn('field', [[Format::Text, 'Hello']], [[Format::Text, 'Guten Tag']]);

        expect(($this->entry)(Format::Text, 'Hello'))->toBe(['Guten Tag', 'human']);
    });

    it('is made from the config, with the memory directory and the pair of the language', function () {
        $config = new TranslationConfig(languages: ['de' => ['locale' => 'de_DE', 'driver' => 'fake']], directory: $this->directory . '/languages');
        $harvest = Harvest::for($config, $config->target('de'));

        $harvest->learn('field', [[Format::Text, 'Hello']], [[Format::Text, 'Hallo']]);

        expect(file_exists($this->directory . '/languages/foehn-translate/memory-en-de.php'))->toBeTrue();
    });
});
