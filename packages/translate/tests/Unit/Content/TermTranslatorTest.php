<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Content\ContentMeta;
use Studiometa\Foehn\Translate\Content\Harvest;
use Studiometa\Foehn\Translate\Content\Outcome;
use Studiometa\Foehn\Translate\Content\SegmentTranslator;
use Studiometa\Foehn\Translate\Content\Status;
use Studiometa\Foehn\Translate\Content\TermTranslator;
use Studiometa\Foehn\Translate\Exceptions\TranslatorException;
use Studiometa\Foehn\Translate\Exceptions\UnavailableException;
use Studiometa\Foehn\Translate\Format;
use Studiometa\Foehn\Translate\Memory\TranslationMemory;
use Studiometa\Foehn\Translate\Run\Budget;
use Studiometa\Foehn\Translate\Tests\Support\FakeMultilingual;
use Studiometa\Foehn\Translate\Tests\Support\RecordingTranslator;

function termFixture(
    int $id,
    string $name = 'Gardens',
    string $description = '',
    int $parent = 0,
    string $taxonomy = 'project_category',
): WP_Term {
    $term = new WP_Term();
    $term->term_id = $id;
    $term->name = $name;
    $term->description = $description;
    $term->parent = $parent;
    $term->taxonomy = $taxonomy;
    $GLOBALS['wp_stub_term_objects'][$id] = $term;

    return $term;
}

beforeEach(function () {
    wp_stub_reset();
    $GLOBALS['wp_stub_term_objects'] = [];
    $GLOBALS['wp_stub_term_meta'] = [];
    unset($GLOBALS['wp_stub_update_term']);

    $this->directory = translateTempDirectory();
    $this->multilingual = new FakeMultilingual();
    $this->multilingual->languageOf[5] = 'en';
    $this->language = new TargetLanguage('de', 'de_DE', 'en-de', 'fake');
    $this->segments = fn(): SegmentTranslator => new SegmentTranslator(
        new TranslationMemory($this->directory),
        new RecordingTranslator(),
        $this->language,
        Budget::unlimited(),
    );
    $this->translator = fn(?FakeMultilingual $writer = null): TermTranslator => new TermTranslator(
        $this->multilingual,
        $writer,
    );
    $this->source = termFixture(5, 'Gardens', 'Green <em>places</em>');
    // The term that Polylang saves.
    termFixture(100, '[de] Gardens', '[de] Green <em>places</em>');
});

afterEach(function () {
    translateRemoveDirectory($this->directory);
});

/**
 * The German translation, linked to the source with the digests of the plugin.
 */
function germanTerm(
    FakeMultilingual $multilingual,
    WP_Term $source,
    bool $edited = false,
    string $sourceDigest = '',
): WP_Term {
    $multilingual->languageOf[100] = 'de';
    $multilingual->groups[5] = $multilingual->groups[100] = ['en' => 5, 'de' => 100];
    $german = $GLOBALS['wp_stub_term_objects'][100];
    $GLOBALS['wp_stub_term_meta'][100] = [
        ContentMeta::DIGEST => $edited ? 'other' : ContentMeta::digest($german->name, $german->description, ''),
        ContentMeta::SOURCE_DIGEST => $sourceDigest !== ''
            ? $sourceDigest
            : ContentMeta::digest($source->name, $source->description, ''),
    ];

    return $german;
}

describe('TermTranslator', function () {
    it('copies the ACF reference of each meta that the translation has', function () {
        $writer = $this->multilingual;
        $writer->nextTerm = 100;
        $GLOBALS['wp_stub_term_meta'][5] = ['_opening_day' => 'field_opening_day', '_unused' => 'field_unused'];
        // What Polylang copied.
        $GLOBALS['wp_stub_term_meta'][100] = ['opening_day' => '20300101'];

        ($this->translator)($writer)->translate($this->source, $this->language, ($this->segments)());

        expect($GLOBALS['wp_stub_term_meta'][100]['_opening_day'])->toBe('field_opening_day');
        expect($GLOBALS['wp_stub_term_meta'][100])->not->toHaveKey('_unused');
    });

    it('creates the translation of a term, copies its meta and stores the digests', function () {
        $writer = $this->multilingual;
        $writer->nextTerm = 100;

        $outcome = ($this->translator)($writer)->translate($this->source, $this->language, ($this->segments)());

        expect($outcome)->toBe(Outcome::Created);
        expect($writer->insertedTerms)->toBe([
            [
                '[de] Gardens',
                'project_category',
                'de',
                [
                    'description' => '[de] Green <em>places</em>',
                    'parent' => 0,
                    'translations' => ['en' => 5],
                ],
            ],
        ]);
        expect($writer->termCopies)->toBe([[5, 100, 'de']]);
        expect($writer->groups[5])->toBe(['en' => 5, 'de' => 100]);

        $meta = $GLOBALS['wp_stub_term_meta'][100];

        expect($meta[ContentMeta::AI_TRANSLATED])->toBe('1');
        expect($meta[ContentMeta::SOURCE_DIGEST])->toBe(ContentMeta::digest('Gardens', 'Green <em>places</em>', ''));
        expect($meta[ContentMeta::DIGEST])->toBe(ContentMeta::digest('[de] Gardens', '[de] Green <em>places</em>', ''));
        expect(array_key_exists(ContentMeta::FIELDS, $meta))->toBeFalse();
        expect($meta[ContentMeta::REVIEW])->toBe('machine');
    });

    it('translates a term with no description, and a name that is a number', function () {
        $source = termFixture(6, '2024');
        $this->multilingual->nextTerm = 100;

        ($this->translator)($this->multilingual)->translate($source, $this->language, ($this->segments)());

        expect($this->multilingual->insertedTerms[0][0])->toBe('2024');
        expect($this->multilingual->insertedTerms[0][3]['description'])->toBe('');
    });

    it('puts a new translation under the translation of the parent', function () {
        $parent = termFixture(4, 'Parks');
        $this->multilingual->groups[4] = ['en' => 4, 'de' => 40];
        $this->source->parent = 4;
        $this->multilingual->nextTerm = 100;

        ($this->translator)($this->multilingual)->translate($this->source, $this->language, ($this->segments)());

        expect($this->multilingual->insertedTerms[0][3]['parent'])->toBe(40);
    });

    it('uses no parent when the parent has no translation, or does not exist', function () {
        termFixture(4, 'Parks');
        $this->source->parent = 4;
        $this->multilingual->nextTerm = 100;
        ($this->translator)($this->multilingual)->translate($this->source, $this->language, ($this->segments)());

        $this->source->parent = 99;
        $this->multilingual->nextTerm = 100;
        $this->multilingual->groups = [];
        $this->multilingual->languageOf[100] = 'en';
        ($this->translator)($this->multilingual)->translate($this->source, $this->language, ($this->segments)());

        expect($this->multilingual->insertedTerms[0][3]['parent'])->toBe(0);
        expect($this->multilingual->insertedTerms[1][3]['parent'])->toBe(0);
    });

    it('is untranslated, then translated, then outdated when the source changes', function () {
        $translator = ($this->translator)($this->multilingual);
        $this->multilingual->nextTerm = 100;

        expect($translator->status($this->source, 'de'))->toBe(Status::Untranslated);

        $translator->translate($this->source, $this->language, ($this->segments)());

        expect($translator->status($this->source, 'de'))->toBe(Status::Translated);
        expect($translator->translate($this->source, $this->language, ($this->segments)()))->toBe(Outcome::UpToDate);

        $this->source->name = 'Parks';

        expect($translator->status($this->source, 'de'))->toBe(Status::Outdated);
    });

    it('updates the translation of a term whose source changed, with its parent', function () {
        $german = germanTerm($this->multilingual, $this->source, sourceDigest: 'old');
        termFixture(4, 'Parks');
        $this->multilingual->groups[4] = ['en' => 4, 'de' => 40];
        $this->source->parent = 4;

        $outcome = ($this->translator)($this->multilingual)
            ->translate($this->source, $this->language, ($this->segments)());

        expect($outcome)->toBe(Outcome::Updated);

        $call = wp_stub_get_calls('wp_update_term')[0]['args'];

        expect($call['term'])->toBe(100);
        expect($call['taxonomy'])->toBe('project_category');
        expect($call['args'])->toBe([
            'name' => '[de] Gardens',
            'description' => '[de] Green <em>places</em>',
            'parent' => 40,
        ]);
        expect($this->multilingual->insertedTerms)->toBe([]);
        expect($this->multilingual->termCopies)->toBe([[5, 100, 'de']]);
    });

    it('leaves a translation that a person wrote or changed', function () {
        $translator = ($this->translator)($this->multilingual);
        germanTerm($this->multilingual, $this->source, edited: true, sourceDigest: 'old');

        expect($translator->status($this->source, 'de'))->toBe(Status::Edited);
        expect($translator->translate($this->source, $this->language, ($this->segments)()))->toBe(Outcome::Edited);

        // No digest at all: Føhn never wrote it.
        $GLOBALS['wp_stub_term_meta'] = [];

        expect($translator->status($this->source, 'de'))->toBe(Status::Unmanaged);
        expect($translator->translate($this->source, $this->language, ($this->segments)()))->toBe(Outcome::Unmanaged);

        // Not even when a person asks to translate it again.
        expect($translator->translate($this->source, $this->language, ($this->segments)(), true))
            ->toBe(Outcome::Unmanaged);
        expect(wp_stub_get_calls('wp_update_term'))->toBe([]);
        expect($this->multilingual->insertedTerms)->toBe([]);
    });

    it('says untranslated for a translation that is not readable', function () {
        $this->multilingual->groups[5] = ['en' => 5, 'de' => 999];

        expect(($this->translator)($this->multilingual)->status($this->source, 'de'))->toBe(Status::Untranslated);
    });

    it('needs a writer', function () {
        ($this->translator)()->translate($this->source, $this->language, ($this->segments)());
    })->throws(UnavailableException::class);

    it('fails when WordPress does not insert the term', function () {
        $this->multilingual->nextTerm = new WP_Error('term_exists', 'It exists.');

        ($this->translator)($this->multilingual)->translate($this->source, $this->language, ($this->segments)());
    })->throws(TranslatorException::class, 'did not save the translation of term 5 into "de": It exists.');

    it('fails when WordPress does not update the term', function () {
        germanTerm($this->multilingual, $this->source, sourceDigest: 'old');
        $GLOBALS['wp_stub_update_term'] = new WP_Error('bad', 'Nope.');

        ($this->translator)($this->multilingual)->translate($this->source, $this->language, ($this->segments)());
    })->throws(TranslatorException::class, 'Nope.');

    it('fails when the new term is not readable', function () {
        $this->multilingual->nextTerm = 555;

        ($this->translator)($this->multilingual)->translate($this->source, $this->language, ($this->segments)());
    })->throws(TranslatorException::class, 'The translation 555 of term 5 is not readable.');

    it('translates the term meta that wpml-config.xml marks, and keeps them in the digest', function () {
        add_filter('pll_term_metas_to_export', static fn(array $keys): array => [...$keys, 'intro' => 1]);
        $GLOBALS['wp_stub_term_meta'][5]['intro'] = 'Welcome';
        $this->multilingual->nextTerm = 100;
        $translator = ($this->translator)($this->multilingual);

        $translator->translate($this->source, $this->language, ($this->segments)());

        $meta = $GLOBALS['wp_stub_term_meta'][100];

        expect($meta['intro'])->toBe('[de] Welcome');
        expect($meta[ContentMeta::FIELDS])->toBe('["intro"]');
        expect($translator->status($this->source, 'de'))->toBe(Status::Translated);

        $GLOBALS['wp_stub_term_meta'][5]['intro'] = 'Hello';

        expect($translator->status($this->source, 'de'))->toBe(Status::Outdated);

        $GLOBALS['wp_stub_term_meta'][100]['intro'] = 'Written by a person';

        expect($translator->status($this->source, 'de'))->toBe(Status::Edited);
    });

    it('removes the list of fields when the translation has none any more', function () {
        germanTerm($this->multilingual, $this->source, sourceDigest: 'old');
        $GLOBALS['wp_stub_term_meta'][100][ContentMeta::FIELDS] = '["gone"]';

        ($this->translator)($this->multilingual)->translate($this->source, $this->language, ($this->segments)());

        expect(array_key_exists(ContentMeta::FIELDS, $GLOBALS['wp_stub_term_meta'][100]))->toBeFalse();
    });
});

describe('TermTranslator learning', function () {
    beforeEach(function () {
        $this->memory = new TranslationMemory($this->directory);
        $this->memory->put('en', 'de', Format::Text, 'Gardens', '[de] Gardens', 'fake', '1');
        $this->memory->put(
            'en',
            'de',
            Format::Html,
            'Green <em>places</em>',
            '[de] Green <em>places</em>',
            'fake',
            '1',
        );
        $this->entry = fn(Format $format, string $source): ?array => (
            new TranslationMemory($this->directory)->getEntries('en', 'de', $format, [$source])[$source] ?? null
        );
        // A translation of Føhn that a person changed: the name.
        $this->edited = function (bool $machine = true, bool $keys = true): WP_Term {
            $german = germanTerm($this->multilingual, $this->source, edited: true);
            $german->name = 'Gaerten';

            if ($machine) {
                $GLOBALS['wp_stub_term_meta'][100][ContentMeta::AI_TRANSLATED] = '1';
            }

            if ($keys) {
                $GLOBALS['wp_stub_term_meta'][100][ContentMeta::SEGMENTS] = (string) json_encode([
                    'name' => [TranslationMemory::key(Format::Text, 'Gardens')],
                    'description' => [TranslationMemory::key(Format::Html, 'Green <em>places</em>')],
                ]);
            }

            return $german;
        };
    });

    it('stores the keys of the segments that it translates', function () {
        add_filter('pll_term_metas_to_export', static fn(array $keys): array => [...$keys, 'intro' => 1]);
        $GLOBALS['wp_stub_term_meta'][5]['intro'] = 'Welcome';
        $this->multilingual->nextTerm = 100;

        ($this->translator)($this->multilingual)->translate($this->source, $this->language, ($this->segments)());

        expect(json_decode($GLOBALS['wp_stub_term_meta'][100][ContentMeta::SEGMENTS], true))->toBe([
            'name' => [TranslationMemory::key(Format::Text, 'Gardens')],
            'description' => [TranslationMemory::key(Format::Html, 'Green <em>places</em>')],
            'field:intro' => [TranslationMemory::key(Format::Text, 'Welcome')],
        ]);
    });

    it('learns what a person wrote in a translation of Føhn, when a run finds it edited', function () {
        ($this->edited)();
        $segments = ($this->segments)();

        $outcome = ($this->translator)($this->multilingual)->translate($this->source, $this->language, $segments);

        expect($outcome)->toBe(Outcome::Edited);
        expect($segments->harvest->learned)->toBe(1);
        expect(($this->entry)(Format::Text, 'Gardens'))->toBe(['Gaerten', 'human']);
        expect(wp_stub_get_calls('wp_update_term'))->toBe([]);
    });

    it('does not learn from a translation that a person wrote', function () {
        ($this->edited)(machine: false);
        $segments = ($this->segments)();

        ($this->translator)($this->multilingual)->translate($this->source, $this->language, $segments);

        expect($segments->harvest->learned)->toBe(0);
    });

    it('learns nothing from a translation with no stored keys when the source changed since', function () {
        ($this->edited)(keys: false);
        $this->source->name = 'Parks';
        $segments = ($this->segments)();

        ($this->translator)($this->multilingual)->translate($this->source, $this->language, $segments);

        expect($segments->harvest->learned)->toBe(0);
        expect($segments->harvest->unaligned)->toBe(['term 100']);
    });

    it('pairs by position a translation with no stored keys, while the source is the same', function () {
        ($this->edited)(keys: false);
        $segments = ($this->segments)();

        ($this->translator)($this->multilingual)->translate($this->source, $this->language, $segments);

        expect(($this->entry)(Format::Text, 'Gardens'))->toBe(['Gaerten', 'human']);
    });

    it('translates an edited term again, and keeps the text of the person for the segments that did not change', function () {
        ($this->edited)();
        $this->source->description = 'Green <em>spaces</em>';
        $engine = new RecordingTranslator();
        $segments = new SegmentTranslator(
            new TranslationMemory($this->directory),
            $engine,
            $this->language,
            Budget::unlimited(),
        );

        $outcome = ($this->translator)($this->multilingual)->translate($this->source, $this->language, $segments, true);

        expect($outcome)->toBe(Outcome::Updated);
        expect($engine->calls)->toBe([[['Green <em>spaces</em>'], Format::Html]]);
        expect(wp_stub_get_calls('wp_update_term')[0]['args']['args'])->toMatchArray([
            'name' => 'Gaerten',
            'description' => '[de] Green <em>spaces</em>',
        ]);
        expect($GLOBALS['wp_stub_term_meta'][100][ContentMeta::REVIEW])->toBe('machine');
    });

    it('translates again a term that a person wrote, when it is asked', function () {
        ($this->edited)(machine: false);
        $segments = ($this->segments)();

        $outcome = ($this->translator)($this->multilingual)->translate($this->source, $this->language, $segments, true);

        expect($outcome)->toBe(Outcome::Updated);
        expect($segments->harvest->learned)->toBe(1);
    });

    it('learns the translated meta that a person changed', function () {
        add_filter('pll_term_metas_to_export', static fn(array $keys): array => [...$keys, 'intro' => 1]);
        $GLOBALS['wp_stub_term_meta'][5]['intro'] = 'Welcome';
        $this->memory->put('en', 'de', Format::Text, 'Welcome', '[de] Welcome', 'fake', '1');
        ($this->edited)();
        $GLOBALS['wp_stub_term_meta'][100]['intro'] = 'Willkommen';
        $GLOBALS['wp_stub_term_meta'][100][ContentMeta::FIELDS] = '["intro"]';
        $GLOBALS['wp_stub_term_meta'][100][ContentMeta::SEGMENTS] = (string) json_encode([
            'name' => [TranslationMemory::key(Format::Text, 'Gardens')],
            'description' => [TranslationMemory::key(Format::Html, 'Green <em>places</em>')],
            'field:intro' => [TranslationMemory::key(Format::Text, 'Welcome')],
        ]);
        $segments = ($this->segments)();

        ($this->translator)($this->multilingual)->translate($this->source, $this->language, $segments);

        expect(($this->entry)(Format::Text, 'Welcome'))->toBe(['Willkommen', 'human']);
    });

    it('learns what a person approves, or checks', function () {
        $german = germanTerm($this->multilingual, $this->source);
        $GLOBALS['wp_stub_term_meta'][100][ContentMeta::AI_TRANSLATED] = '1';
        $harvest = new Harvest($this->memory, 'en', 'de');
        $translator = ($this->translator)();

        expect($translator->approve($german, $this->source, $harvest))->toBeTrue();
        expect($harvest->learned)->toBe(2);

        // The source changed, and a person changed the translation: the person checks it.
        $this->source->description = 'Another';
        $german->name = 'Gaerten';
        $GLOBALS['wp_stub_term_meta'][100][ContentMeta::SEGMENTS] = (string) json_encode([
            'name' => [TranslationMemory::key(Format::Text, 'Gardens')],
            'description' => [],
        ]);

        expect($translator->approve($german, $this->source, $harvest))->toBeTrue();
        expect(($this->entry)(Format::Text, 'Gardens'))->toBe(['Gaerten', 'human']);
        expect($translator->approve($german, $this->source))->toBeFalse();
    });

    it('learns nothing from a term that Føhn did not write, even with the marker of a machine', function () {
        ($this->edited)();
        // No digest: Føhn never wrote it.
        $GLOBALS['wp_stub_term_meta'][100] = [ContentMeta::AI_TRANSLATED => '1'];
        $segments = ($this->segments)();

        $outcome = ($this->translator)($this->multilingual)->translate($this->source, $this->language, $segments, true);

        expect($outcome)->toBe(Outcome::Unmanaged);
        expect($segments->harvest->learned)->toBe(0);
        expect(($this->entry)(Format::Text, 'Gardens')[1])->toBe('fake');
    });

    it('approves with no harvest', function () {
        $german = germanTerm($this->multilingual, $this->source);
        $GLOBALS['wp_stub_term_meta'][100][ContentMeta::AI_TRANSLATED] = '1';

        expect(($this->translator)()->approve($german, $this->source))->toBeTrue();
        expect(($this->entry)(Format::Text, 'Gardens')[1])->toBe('fake');
    });
});

describe('ContentMeta for terms', function () {
    it('keeps its keys out of the term meta that Polylang copies', function () {
        $filtered = new ContentMeta()->excludeFromPolylangTerms([
            'x',
            ContentMeta::DIGEST,
            ContentMeta::SOURCE_DIGEST,
            ContentMeta::AI_TRANSLATED,
            ContentMeta::FIELDS,
            'y',
        ]);

        expect($filtered)->toBe(['x', 'y']);
    });
});
