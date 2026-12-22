<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Content\Outcome;
use Studiometa\Foehn\Translate\Content\SegmentTranslator;
use Studiometa\Foehn\Translate\Content\Status;
use Studiometa\Foehn\Translate\Exceptions\UnavailableException;
use Studiometa\Foehn\Translate\Memory\TranslationMemory;
use Studiometa\Foehn\Translate\Options\PolylangStrings;
use Studiometa\Foehn\Translate\Run\Budget;
use Studiometa\Foehn\Translate\Tests\Support\RecordingTranslator;

beforeEach(function () {
    wp_stub_reset();
    stringStubsReset();
    $GLOBALS['wp_stub_term_meta'] = [];

    $this->directory = translateTempDirectory();
    $this->language = new TargetLanguage('fr', 'fr_FR', 'en-fr', 'fake');
    $this->segments = fn(): SegmentTranslator => new SegmentTranslator(
        new TranslationMemory($this->directory),
        new RecordingTranslator(),
        $this->language,
        Budget::unlimited(),
    );
    $this->strings = new PolylangStrings();
    $this->first = fn(PolylangStrings $strings) => array_values($strings->sources())[0];

    stringStub('blogname', 'Gardens', multiline: true);
});

afterEach(function () {
    stringStubsReset();
    translateRemoveDirectory($this->directory);
});

/**
 * What Føhn recorded for the language.
 *
 * @return array<string, array{source: string, digest: string}>
 */
function stringRecord(): array
{
    return json_decode($GLOBALS['wp_stub_term_meta'][900][PolylangStrings::RECORD], true);
}

describe('PolylangStrings sources', function () {
    it('lists the texts, by the key of Polylang', function () {
        stringStub('tagline', 'Green <em>places</em>', 'Theme', true);

        $sources = new PolylangStrings()->sources();

        expect(array_keys($sources))->toBe([md5('Gardens'), md5('Green <em>places</em>')]);
        expect($sources[md5('Gardens')]->name)->toBe('blogname');
        expect($sources[md5('Green <em>places</em>')]->context)->toBe('Theme');
        expect($sources[md5('Green <em>places</em>')]->multiline)->toBeTrue();
    });

    it('leaves out the formats, the numbers, the URLs and the strings that are not text', function () {
        stringStub('date_format', 'F j, Y');
        stringStub('time_format', 'g:i a');
        stringStub('phone', '0102030405');
        stringStub('site', 'https://example.test/path');
        PLL_Admin_Strings::$registered['broken'] = 'not a string entry';
        PLL_Admin_Strings::$registered['array'] = ['name' => 'x', 'string' => ['a']];

        expect(array_keys(new PolylangStrings()->sources()))->toBe([md5('Gardens')]);
    });

    it('reads the list once', function () {
        $strings = new PolylangStrings();
        $strings->sources();
        stringStub('tagline', 'Other text');

        expect($strings->sources())->toHaveCount(1);
    });
});

describe('PolylangStrings translate', function () {
    it('translates a string that has no translation, and saves it as Polylang does', function () {
        $source = ($this->first)($this->strings);

        expect($this->strings->status($source, 'fr'))->toBe(Status::Untranslated);
        expect($this->strings->translate($source, $this->language, ($this->segments)()))->toBe(Outcome::Created);

        expect($GLOBALS['pll_stub_mo']['fr'])->toBe(['Gardens' => '[fr] Gardens']);
        expect(stringRecord())->toBe([sha1('Gardens') => ['source' => 'Gardens', 'digest' => sha1('[fr] Gardens')]]);
        expect($this->strings->status($source, 'fr'))->toBe(Status::Translated);
        expect($this->strings->translate($source, $this->language, ($this->segments)()))->toBe(Outcome::UpToDate);
    });

    it('translates HTML as HTML', function () {
        stringStub('widget_text', '<p>Green <em>places</em></p>', 'Widget', true);
        $source = array_values($this->strings->sources())[1];

        $this->strings->translate($source, $this->language, ($this->segments)());

        expect($GLOBALS['pll_stub_mo']['fr']['<p>Green <em>places</em></p>'])
            ->toBe('[fr] <p>Green <em>places</em></p>');
    });

    it('runs the filter that sanitizes the translations of Polylang', function () {
        $arguments = [];
        add_filter(
            'pll_sanitize_string_translation',
            function (string $translation, ...$more) use (&$arguments): string {
                $arguments = $more;

                return strtoupper($translation);
            },
            10,
            5,
        );

        $this->strings->translate(($this->first)($this->strings), $this->language, ($this->segments)());

        expect($GLOBALS['pll_stub_mo']['fr']['Gardens'])->toBe('[FR] GARDENS');
        expect($arguments)->toBe(['blogname', 'WordPress', 'Gardens', '']);
        expect(stringRecord()[sha1('Gardens')]['digest'])->toBe(sha1('[FR] GARDENS'));
    });

    it('says up to date the second time, also when the translation is the source text', function () {
        // A site title such as a brand name has the same text in each language.
        $same = fn(): SegmentTranslator => new SegmentTranslator(
            new TranslationMemory($this->directory),
            new RecordingTranslator(static fn(string $text): string => $text),
            $this->language,
            Budget::unlimited(),
        );
        $source = ($this->first)($this->strings);

        expect($this->strings->translate($source, $this->language, $same()))->toBe(Outcome::Created);
        expect($GLOBALS['pll_stub_mo']['fr']['Gardens'])->toBe('Gardens');
        expect($this->strings->status($source, 'fr'))->toBe(Status::Translated);

        $again = new PolylangStrings();

        expect($again->translate(($this->first)($again), $this->language, $same()))->toBe(Outcome::UpToDate);
    });

    it('says up to date the second time for a translation of the engine', function () {
        $source = ($this->first)($this->strings);

        expect($this->strings->translate($source, $this->language, ($this->segments)()))->toBe(Outcome::Created);

        $again = new PolylangStrings();

        expect($again->translate(($this->first)($again), $this->language, ($this->segments)()))->toBe(Outcome::UpToDate);
    });

    it('says edited, not unmanaged, for a translation that Føhn wrote and a person changed', function () {
        $source = ($this->first)($this->strings);
        $this->strings->translate($source, $this->language, ($this->segments)());
        $GLOBALS['pll_stub_mo']['fr']['Gardens'] = 'Jardins';

        expect($this->strings->status($source, 'fr'))->toBe(Status::Edited);
        expect($this->strings->translate($source, $this->language, ($this->segments)()))->toBe(Outcome::Edited);
    });

    it('never changes a translation that a person wrote', function () {
        $GLOBALS['pll_stub_mo']['fr'] = ['Gardens' => 'Jardins'];
        $source = ($this->first)($this->strings);

        expect($this->strings->status($source, 'fr'))->toBe(Status::Unmanaged);
        expect($this->strings->translate($source, $this->language, ($this->segments)()))->toBe(Outcome::Unmanaged);
        expect($GLOBALS['pll_stub_mo']['fr'])->toBe(['Gardens' => 'Jardins']);
    });

    it('never changes a translation of Føhn that a person changed', function () {
        $source = ($this->first)($this->strings);
        $this->strings->translate($source, $this->language, ($this->segments)());
        $GLOBALS['pll_stub_mo']['fr']['Gardens'] = 'Jardins';

        expect($this->strings->status($source, 'fr'))->toBe(Status::Edited);
        expect($this->strings->translate($source, $this->language, ($this->segments)()))->toBe(Outcome::Edited);
        expect($GLOBALS['pll_stub_mo']['fr']['Gardens'])->toBe('Jardins');
    });

    it('translates again a text that Polylang moved, and removes the old translation', function () {
        $this->strings->translate(($this->first)($this->strings), $this->language, ($this->segments)());

        // The site title changed: Polylang copies the translation to the new text.
        PLL_Admin_Strings::$registered = [];
        stringStub('blogname', 'Parks', multiline: true);
        $GLOBALS['pll_stub_mo']['fr']['Parks'] = '[fr] Gardens';
        $strings = new PolylangStrings();
        $source = ($this->first)($strings);

        expect($strings->status($source, 'fr'))->toBe(Status::Outdated);
        expect($strings->translate($source, $this->language, ($this->segments)()))->toBe(Outcome::Updated);
        expect($GLOBALS['pll_stub_mo']['fr'])->toBe(['Parks' => '[fr] Parks']);
        expect(array_keys(stringRecord()))->toBe([sha1('Parks')]);
    });

    it('keeps the translation of a person for a text that does not exist any more', function () {
        $this->strings->translate(($this->first)($this->strings), $this->language, ($this->segments)());
        $GLOBALS['pll_stub_mo']['fr']['Gardens'] = 'Jardins';

        PLL_Admin_Strings::$registered = [];
        stringStub('blogname', 'Parks');
        $strings = new PolylangStrings();
        $strings->translate(($this->first)($strings), $this->language, ($this->segments)());

        expect($GLOBALS['pll_stub_mo']['fr'])->toBe(['Gardens' => 'Jardins', 'Parks' => '[fr] Parks']);
        expect(array_keys(stringRecord()))->toBe([sha1('Parks')]);
    });

    it('does not take a translation that another string has for a translation that moved', function () {
        stringStub('tagline', 'Parks');
        $strings = new PolylangStrings();
        [$gardens, $parks] = array_values($strings->sources());
        $strings->translate($gardens, $this->language, ($this->segments)());
        $GLOBALS['pll_stub_mo']['fr']['Parks'] = '[fr] Gardens';

        // The text of "Gardens" is still registered: the translation of "Parks" is a person's copy.
        expect($strings->status($parks, 'fr'))->toBe(Status::Unmanaged);
    });

    it('keeps the record of the strings that still exist', function () {
        stringStub('tagline', 'Parks');
        [$gardens, $parks] = array_values($this->strings->sources());
        $this->strings->translate($gardens, $this->language, ($this->segments)());
        $this->strings->translate($parks, $this->language, ($this->segments)());

        expect(array_keys(stringRecord()))->toBe([sha1('Gardens'), sha1('Parks')]);
        expect($GLOBALS['pll_stub_mo']['fr'])->toBe(['Gardens' => '[fr] Gardens', 'Parks' => '[fr] Parks']);
    });

    it('has no language for a code that Polylang does not know', function () {
        expect(fn() => $this->strings->status(($this->first)($this->strings), 'de'))
            ->toThrow(UnavailableException::class, 'Polylang has no language "de".');
    });
});

describe('PolylangStrings learning', function () {
    it('learns what a person wrote in a string that Føhn translated', function () {
        $source = ($this->first)($this->strings);
        $this->strings->translate($source, $this->language, ($this->segments)());
        $GLOBALS['pll_stub_mo']['fr']['Gardens'] = 'Jardins';
        $segments = ($this->segments)();

        expect($this->strings->translate($source, $this->language, $segments))->toBe(Outcome::Edited);
        expect($segments->harvest->learned)->toBe(1);
        expect(new TranslationMemory($this->directory)->getEntries('en', 'fr', Studiometa\Foehn\Translate\Format::Text, ['Gardens']))->toBe(['Gardens' => ['Jardins', 'human']]);
    });

    it('learns nothing from a string that a person wrote', function () {
        $GLOBALS['pll_stub_mo']['fr'] = ['Gardens' => 'Jardins'];
        $segments = ($this->segments)();

        $this->strings->translate(($this->first)($this->strings), $this->language, $segments);

        expect($segments->harvest->learned)->toBe(0);
    });
});
