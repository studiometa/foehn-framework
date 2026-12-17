<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Format;
use Studiometa\Foehn\Translate\Memory\KeptInSource;
use Studiometa\Foehn\Translate\Memory\TranslationMemory;

beforeEach(function () {
    $this->directory = translateTempDirectory();
    $this->kept = new KeptInSource($this->directory . '/foehn-translate');
    $this->memory = new TranslationMemory($this->directory . '/foehn-translate');
});

afterEach(function () {
    translateRemoveDirectory($this->directory);
});

describe('KeptInSource', function () {
    it('has no text at first, and writes nothing for no text', function () {
        $this->kept->record('en', 'fr', Format::Text, []);

        expect($this->kept->pending($this->memory, 'en', 'fr'))->toBe([]);
        expect(file_exists($this->kept->file('en', 'fr')))->toBeFalse();
    });

    it('keeps the rejected texts of a language pair, once for each text', function () {
        $this->kept->record('en', 'fr', Format::Text, [['source' => 'By %s', 'translation' => 'Par', 'reason' => 'the placeholders differ']]);
        $this->kept->record('en', 'fr', Format::Text, [['source' => 'By %s', 'translation' => 'Par x', 'reason' => 'a placeholder is lost']]);
        $this->kept->record('en', 'fr', Format::Html, [['source' => '<b>Hi</b>', 'translation' => 'Salut', 'reason' => 'the HTML tags differ']]);
        $this->kept->record('en', 'de', Format::Text, [['source' => '2024', 'translation' => '', 'reason' => 'the translation is empty']]);

        expect($this->kept->pending($this->memory, 'en', 'fr'))->toBe([
            ['source' => 'By %s', 'translation' => 'Par x', 'reason' => 'a placeholder is lost'],
            ['source' => '<b>Hi</b>', 'translation' => 'Salut', 'reason' => 'the HTML tags differ'],
        ]);
        expect($this->kept->pending($this->memory, 'en', 'de'))->toHaveCount(1);
    });

    it('drops a text that the memory has a translation of', function () {
        $this->kept->record('en', 'fr', Format::Text, [
            ['source' => 'By %s', 'translation' => 'Par', 'reason' => 'x'],
            ['source' => 'Other', 'translation' => 'Autre', 'reason' => 'y'],
        ]);
        // The same text in another format is another text.
        $this->memory->put('en', 'fr', Format::Html, 'Other', 'Autre', 'human', '');
        $this->memory->put('en', 'fr', Format::Text, 'By %s', 'Par %s', 'human', '');

        expect(array_column($this->kept->pending($this->memory, 'en', 'fr'), 'source'))->toBe(['Other']);
    });

    it('ignores an entry that it cannot read', function () {
        mkdir($this->directory . '/foehn-translate', 0o777, true);
        file_put_contents(
            $this->kept->file('en', 'fr'),
            "<?php return ['a' => 'nope', 'b' => [1, 2], 'c' => ['unknown', 'Text'], 'd' => ['text', 'Fine']];",
        );

        expect($this->kept->pending($this->memory, 'en', 'fr'))->toBe([['source' => 'Fine', 'translation' => '', 'reason' => '']]);
    });
});
