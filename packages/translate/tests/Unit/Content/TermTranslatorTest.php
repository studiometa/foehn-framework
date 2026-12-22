<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Content\ContentMeta;
use Studiometa\Foehn\Translate\Content\Outcome;
use Studiometa\Foehn\Translate\Content\SegmentTranslator;
use Studiometa\Foehn\Translate\Content\Status;
use Studiometa\Foehn\Translate\Content\TermTranslator;
use Studiometa\Foehn\Translate\Exceptions\TranslatorException;
use Studiometa\Foehn\Translate\Exceptions\UnavailableException;
use Studiometa\Foehn\Translate\Memory\TranslationMemory;
use Studiometa\Foehn\Translate\Run\Budget;
use Studiometa\Foehn\Translate\Tests\Support\FakeMultilingual;
use Studiometa\Foehn\Translate\Tests\Support\RecordingTranslator;

function termFixture(int $id, string $name = 'Gardens', string $description = '', int $parent = 0, string $taxonomy = 'project_category'): WP_Term
{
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
    $this->translator = fn(?FakeMultilingual $writer = null): TermTranslator => new TermTranslator($this->multilingual, $writer);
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
function germanTerm(FakeMultilingual $multilingual, WP_Term $source, bool $edited = false, string $sourceDigest = ''): WP_Term
{
    $multilingual->languageOf[100] = 'de';
    $multilingual->groups[5] = $multilingual->groups[100] = ['en' => 5, 'de' => 100];
    $german = $GLOBALS['wp_stub_term_objects'][100];
    $GLOBALS['wp_stub_term_meta'][100] = [
        ContentMeta::DIGEST => $edited ? 'other' : ContentMeta::digest($german->name, $german->description, ''),
        ContentMeta::SOURCE_DIGEST => $sourceDigest !== '' ? $sourceDigest : ContentMeta::digest($source->name, $source->description, ''),
    ];

    return $german;
}

describe('TermTranslator', function () {
    it('creates the translation of a term, copies its meta and stores the digests', function () {
        $writer = $this->multilingual;
        $writer->nextTerm = 100;

        $outcome = ($this->translator)($writer)->translate($this->source, $this->language, ($this->segments)());

        expect($outcome)->toBe(Outcome::Created);
        expect($writer->insertedTerms)->toBe([
            ['[de] Gardens', 'project_category', 'de', [
                'description' => '[de] Green <em>places</em>',
                'parent' => 0,
                'translations' => ['en' => 5],
            ]],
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

        $outcome = ($this->translator)($this->multilingual)->translate($this->source, $this->language, ($this->segments)());

        expect($outcome)->toBe(Outcome::Updated);

        $call = wp_stub_get_calls('wp_update_term')[0]['args'];

        expect($call['term'])->toBe(100);
        expect($call['taxonomy'])->toBe('project_category');
        expect($call['args'])->toBe(['name' => '[de] Gardens', 'description' => '[de] Green <em>places</em>', 'parent' => 40]);
        expect($this->multilingual->insertedTerms)->toBe([]);
        expect($this->multilingual->termCopies)->toBe([[5, 100, 'de']]);
    });

    it('leaves a translation that a person wrote or changed', function () {
        $translator = ($this->translator)($this->multilingual);
        germanTerm($this->multilingual, $this->source, edited: true, sourceDigest: 'old');

        expect($translator->status($this->source, 'de'))->toBe(Status::Edited);
        expect($translator->translate($this->source, $this->language, ($this->segments)()))->toBe(Outcome::Edited);

        // No digest at all: a person wrote it.
        $GLOBALS['wp_stub_term_meta'] = [];

        expect($translator->status($this->source, 'de'))->toBe(Status::Edited);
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

describe('ContentMeta for terms', function () {
    it('keeps its keys out of the term meta that Polylang copies', function () {
        $filtered = new ContentMeta()->excludeFromPolylangTerms(['x', ContentMeta::DIGEST, ContentMeta::SOURCE_DIGEST, ContentMeta::AI_TRANSLATED, ContentMeta::FIELDS, 'y']);

        expect($filtered)->toBe(['x', 'y']);
    });
});
