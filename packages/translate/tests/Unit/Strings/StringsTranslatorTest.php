<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Contracts\Translator;
use Studiometa\Foehn\Translate\Drivers\FakeTranslator;
use Studiometa\Foehn\Translate\Exceptions\TranslatorException;
use Studiometa\Foehn\Translate\Format;
use Studiometa\Foehn\Translate\Memory\TranslationMemory;
use Studiometa\Foehn\Translate\Strings\ExtractedString;
use Studiometa\Foehn\Translate\Strings\StringsTranslator;

/**
 * A translator that records its calls and answers with a function.
 */
function recordingTranslator(?Closure $answer = null): Translator
{
    return new class($answer) implements Translator {
        /** @var list<array{list<string>, Format}> */
        public array $calls = [];

        public function __construct(private readonly ?Closure $answer) {}

        public function translate(array $texts, string $from, string $to, Format $format): array
        {
            $this->calls[] = [$texts, $format];

            return array_map($this->answer ?? static fn(string $text): string => '[' . $to . '] ' . $text, $texts);
        }

        public function name(): string
        {
            return 'recording';
        }

        public function version(): string
        {
            return '7';
        }
    };
}

/**
 * @param list<ExtractedString> $list
 *
 * @return array<string, ExtractedString>
 */
function stringsByKey(array $list): array
{
    $strings = [];

    foreach ($list as $string) {
        $strings[$string->key()] = $string;
    }

    return $strings;
}

beforeEach(function () {
    $this->directory = translateTempDirectory();
    $this->memory = new TranslationMemory($this->directory);
    $this->language = new TargetLanguage('fr', 'fr_FR', 'en-fr', 'fake');
    $this->shipped = ['headers' => ['language' => 'fr_FR', 'plural-forms' => 'nplurals=2; plural=(n > 1);'], 'entries' => []];
    $this->translate = fn(array $strings, ?Translator $translator, array $shipped = null, int $batchSize = 50, int $budget = 0) => (new StringsTranslator(
        $this->memory,
        batchSize: $batchSize,
        timeBudget: $budget,
    ))->translate(stringsByKey($strings), $shipped ?? $this->shipped, $this->language, $translator, 'theme');
});

afterEach(function () {
    translateRemoveDirectory($this->directory);
});

it('applies the foehn/translate/text filter to the strings', function () {
    add_filter('foehn/translate/text', static fn(string $text, string $language): string => $text . ' (' . $language . ')', 10, 2);
    $translator = recordingTranslator(static fn(string $text): string => 'Vraiment ? ' . $text);
    $result = ($this->translate)([new ExtractedString('Hello %s')], $translator);

    expect($result->messages)->toBe(['Hello %s' => 'Vraiment ? Hello %s (fr)']);
    $GLOBALS['wp_stub_filters'] = [];
});

it('translates the strings that no human translation covers, and counts them', function () {
    $translator = recordingTranslator();
    $result = ($this->translate)([new ExtractedString('Hello'), new ExtractedString('Bye')], $translator);

    expect($result->messages)->toBe(['Hello' => '[fr] Hello', 'Bye' => '[fr] Bye']);
    expect([$result->shipped, $result->remembered, $result->translated, $result->rejected, $result->untranslated])->toBe([0, 0, 2, 0, 0]);
    expect($translator->calls)->toHaveCount(1);
});

it('lets the human translation win, and keeps the human strings that the theme no longer has', function () {
    $translator = recordingTranslator();
    $shipped = ['headers' => $this->shipped['headers'], 'entries' => ['Hello' => 'Bonjour (human)', 'Old' => 'Ancien']];
    $result = ($this->translate)([new ExtractedString('Hello'), new ExtractedString('Bye')], $translator, $shipped);

    expect($result->messages)->toBe(['Hello' => 'Bonjour (human)', 'Old' => 'Ancien', 'Bye' => '[fr] Bye']);
    expect($result->shipped)->toBe(1);
    expect($translator->calls[0][0])->toBe(['Bye']);
});

it('asks the translator only for what the memory does not have, and keeps the answers', function () {
    $this->memory->put('en', 'fr', Format::Text, 'Hello', 'Bonjour (memory)', 'fake', '1');
    $translator = recordingTranslator();

    $first = ($this->translate)([new ExtractedString('Hello'), new ExtractedString('Bye')], $translator);

    expect($first->messages)->toBe(['Hello' => 'Bonjour (memory)', 'Bye' => '[fr] Bye']);
    expect([$first->remembered, $first->translated])->toBe([1, 1]);
    expect($translator->calls[0][0])->toBe(['Bye']);
    expect($this->memory->get('en', 'fr', Format::Text, 'Bye'))->toBe('[fr] Bye');

    $second = recordingTranslator();
    $again = ($this->translate)([new ExtractedString('Hello'), new ExtractedString('Bye')], $second);

    expect($second->calls)->toBe([]);
    expect([$again->remembered, $again->translated])->toBe([2, 0]);
});

it('keeps the name and the version of the driver in the memory', function () {
    ($this->translate)([new ExtractedString('Hello')], recordingTranslator());

    $data = include $this->directory . '/memory-en-fr.php';

    expect(array_values($data)[0][1])->toBe('recording');
    expect(array_values($data)[0][2])->toBe('7');
});

it('reads only the memory when it has no translator', function () {
    $this->memory->put('en', 'fr', Format::Text, 'Hello', 'Bonjour', 'fake', '1');

    $result = ($this->translate)([new ExtractedString('Hello'), new ExtractedString('Bye')], null);

    expect($result->messages)->toBe(['Hello' => 'Bonjour']);
    expect([$result->remembered, $result->translated, $result->untranslated])->toBe([1, 0, 1]);
});

it('rejects a translation that loses a placeholder or a tag, and keeps it out of the file and the memory', function () {
    $translator = recordingTranslator(static fn(string $text): string => str_replace(['%s', '</b>'], '', $text));
    $result = ($this->translate)([
        new ExtractedString('Hello %s'),
        new ExtractedString('Hello <b>you</b>'),
        new ExtractedString('Plain'),
    ], $translator);

    expect($result->messages)->toBe(['Plain' => 'Plain']);
    expect([$result->rejected, $result->untranslated, $result->translated])->toBe([2, 2, 1]);
    expect($this->memory->getMany('en', 'fr', Format::Text, ['Hello %s']))->toBe([]);
});

it('names the rejected texts, with the translation of the engine and the reason', function () {
    $translator = recordingTranslator(static fn(string $text): string => str_replace(['%s', '</b>'], '', $text));
    $result = ($this->translate)([new ExtractedString('Hello %s'), new ExtractedString('Hello <b>you</b>')], $translator);

    expect($result->rejections)->toBe([
        ['source' => 'Hello %s', 'translation' => 'Hello ', 'reason' => 'the placeholders differ'],
        ['source' => 'Hello <b>you</b>', 'translation' => 'Hello <b>you', 'reason' => 'the HTML tags differ'],
    ]);
});

it('sends HTML and plain text to the translator in their own batches', function () {
    $translator = recordingTranslator();
    ($this->translate)([new ExtractedString('Plain'), new ExtractedString('With <em>tag</em>')], $translator);

    expect($translator->calls)->toHaveCount(2);
    expect(array_map(static fn(array $call): string => $call[1]->value, $translator->calls))->toBe(['text', 'html']);
});

it('cuts the texts in batches of the batch size', function () {
    $translator = recordingTranslator();
    ($this->translate)([
        new ExtractedString('One'),
        new ExtractedString('Two'),
        new ExtractedString('Three'),
    ], $translator, null, 2);

    expect(array_map(static fn(array $call): array => $call[0], $translator->calls))->toBe([['One', 'Two'], ['Three']]);
});

it('translates the singular and the plural of a plural string, and fills the forms', function () {
    $result = ($this->translate)([new ExtractedString('%d cat', '%d cats')], new FakeTranslator());

    expect($result->messages)->toBe(['%d cat' => "[fr] %d cat\0[fr] %d cats"]);
});

it('keeps a plural string whose singular and plural are the same text', function () {
    $translator = recordingTranslator();
    $result = ($this->translate)([new ExtractedString('%d series', '%d series')], $translator);

    expect($result->messages)->toBe(['%d series' => "[fr] %d series\0[fr] %d series"]);
    expect($translator->calls[0][0])->toBe(['%d series']);
});

it('fills every extra form of a language with more forms with the plural', function () {
    $this->language = new TargetLanguage('ru', 'ru_RU', 'en-ru', 'fake');
    $result = ($this->translate)([new ExtractedString('%d cat', '%d cats')], new FakeTranslator(), ['headers' => [], 'entries' => []]);

    expect($result->headers['plural-forms'])->toStartWith('nplurals=3');
    expect($result->messages['%d cat'])->toBe("[ru] %d cat\0[ru] %d cats\0[ru] %d cats");
});

it('gives one form to a language that has one form', function () {
    $this->language = new TargetLanguage('ja', 'ja', 'en-ja', 'fake');
    $result = ($this->translate)([new ExtractedString('%d cat', '%d cats')], new FakeTranslator(), ['headers' => [], 'entries' => []]);

    expect($result->messages['%d cat'])->toBe('[ja] %d cat');
});

it('leaves a plural string out when its plural is rejected', function () {
    $translator = recordingTranslator(static fn(string $text): string => str_contains($text, 'cats') ? 'chats' : '[fr] ' . $text);
    $result = ($this->translate)([new ExtractedString('%d cat', '%d cats')], $translator);

    expect($result->messages)->toBe([]);
    expect($result->untranslated)->toBe(1);
});

it('keys a string with a context by context, the 4th control character and the singular', function () {
    $result = ($this->translate)([new ExtractedString('Post', null, 'noun'), new ExtractedString('Post')], new FakeTranslator());

    expect(array_keys($result->messages))->toBe(["noun\4Post", 'Post']);
});

it('writes the headers: the locale, the plural forms of the locale, and the human headers over them', function () {
    $result = ($this->translate)([new ExtractedString('Hello')], new FakeTranslator(), ['headers' => [], 'entries' => []]);

    expect($result->headers)->toBe([
        'language' => 'fr_FR',
        'plural-forms' => 'nplurals=2; plural=(n > 1);',
        'x-generator' => 'studiometa/foehn-translate',
        'domain' => 'theme',
    ]);

    $shipped = ['headers' => ['plural-forms' => 'nplurals=2; plural=n > 1;', 'project-id-version' => 'Theme 1'], 'entries' => []];
    $result = ($this->translate)([new ExtractedString('Hello')], new FakeTranslator(), $shipped);

    expect($result->headers['plural-forms'])->toBe('nplurals=2; plural=n > 1;');
    expect($result->headers['project-id-version'])->toBe('Theme 1');
});

it('fails when the translator gives another number of translations, and keeps the earlier batches', function () {
    $translator = new class implements Translator {
        public int $calls = 0;

        public function translate(array $texts, string $from, string $to, Format $format): array
        {
            return ++$this->calls === 1 ? array_map(static fn(string $t): string => 'T ' . $t, $texts) : [];
        }

        public function name(): string
        {
            return 'broken';
        }

        public function version(): string
        {
            return '1';
        }
    };

    expect(fn() => ($this->translate)([new ExtractedString('One'), new ExtractedString('Two')], $translator, null, 1))
        ->toThrow(TranslatorException::class, 'The translator gave 0 translations for 1 texts.');
    expect($this->memory->get('en', 'fr', Format::Text, 'One'))->toBe('T One');
});

it('stops calling the translator when the time budget is over, and says so', function () {
    $slow = recordingTranslator(static function (string $text): string {
        usleep(1_200_000);

        return '[fr] ' . $text;
    });
    $result = ($this->translate)([new ExtractedString('One'), new ExtractedString('Two')], $slow, null, 1, 1);

    expect($result->timedOut)->toBeTrue();
    expect($result->messages)->toBe(['One' => '[fr] One']);
    expect($result->untranslated)->toBe(1);
});
