<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Config\TranslationConfig;
use Studiometa\Foehn\Translate\Content\AcfFields;
use Studiometa\Foehn\Translate\Content\BlockSegmenter;
use Studiometa\Foehn\Translate\Content\ContentMeta;
use Studiometa\Foehn\Translate\Content\ContentTranslator;
use Studiometa\Foehn\Translate\Content\FieldMode;
use Studiometa\Foehn\Translate\Content\Outcome;
use Studiometa\Foehn\Translate\Content\OwnedMeta;
use Studiometa\Foehn\Translate\Content\PostContent;
use Studiometa\Foehn\Translate\Content\PostFields;
use Studiometa\Foehn\Translate\Content\SegmentTranslator;
use Studiometa\Foehn\Translate\Content\Status;
use Studiometa\Foehn\Translate\Content\TermTranslator;
use Studiometa\Foehn\Translate\Memory\TranslationMemory;
use Studiometa\Foehn\Translate\Run\Budget;
use Studiometa\Foehn\Translate\Tests\Support\FakeMultilingual;
use Studiometa\Foehn\Translate\Tests\Support\RecordingTranslator;
use Studiometa\Foehn\Translations\TranslationMode;

beforeEach(function () {
    wp_stub_reset();
    $GLOBALS['wp_stub_posts'] = [];
    $GLOBALS['wp_stub_post_meta'] = [];
    $GLOBALS['wp_stub_term_objects'] = [];
    $GLOBALS['wp_stub_term_meta'] = [];
    unset($GLOBALS['wp_stub_insert_post']);

    $this->directory = translateTempDirectory();
    $this->multilingual = new FakeMultilingual();
    $this->language = new TargetLanguage('fr', 'fr_FR', 'en-fr', 'fake');
    $this->engine = new RecordingTranslator();
    $this->segments = fn(): SegmentTranslator => new SegmentTranslator(
        new TranslationMemory($this->directory),
        $this->engine,
        $this->language,
        Budget::unlimited(),
    );
    $this->acf = new AcfFields(static fn(): array => [], static fn(): array => []);
});

afterEach(function () {
    translateRemoveDirectory($this->directory);
});

describe('translate once, on a post', function () {
    beforeEach(function () {
        $this->source = contentPost(1, 'Title', 'Body', 'Short');
        $this->source->post_type = 'project';
        $GLOBALS['wp_stub_post_meta'][1] = ['client' => 'Acme', 'notes' => 'Backstage', 'year' => '2020'];
        $this->multilingual->languageOf[1] = 'en';
        $this->translator = new ContentTranslator(
            new TranslationConfig(source: 'en', languages: ['fr' => ['locale' => 'fr_FR']]),
            $this->multilingual,
            $this->multilingual,
            new PostContent(new BlockSegmenter(static fn(): array => []), static fn(): array => [], static fn(): string => ''),
            new PostFields($this->acf, declared: declaredFields()),
        );
        // Polylang copies the fields that are copied once, and the ones that are translated, over the translation.
        $this->multilingual->onCopyPost = static function (WP_Post $from, WP_Post $to): void {
            foreach (['notes', 'client', 'year'] as $key) {
                update_post_meta($to->ID, $key, get_post_meta($from->ID, $key, true));
            }
        };
    });

    it('translates the field when it creates the translation, and keeps it out of the digests', function () {
        $GLOBALS['wp_stub_insert_post'] = 2;
        contentPost(2, '[fr] Title', 'Body', '[fr] Short');

        $outcome = $this->translator->translate($this->source, $this->language, ($this->segments)());
        $meta = $GLOBALS['wp_stub_post_meta'][2];

        expect($outcome)->toBe(Outcome::Created);
        expect($meta['client'])->toBe('[fr] Acme');
        expect($meta['notes'])->toBe('[fr] Backstage');
        expect($meta[ContentMeta::FIELDS])->toBe('["client"]');
        expect($meta[ContentMeta::SOURCE_DIGEST])->toBe(
            ContentMeta::digest('Title', 'Body', 'Short', ['client' => 'Acme']),
        );
    });

    it('leaves the field to the translation after that: no overwrite, no outdated status', function () {
        $GLOBALS['wp_stub_insert_post'] = 2;
        contentPost(2, '[fr] Title', 'Body', '[fr] Short');
        $this->translator->translate($this->source, $this->language, ($this->segments)());

        // A person writes the field in the translation, and the source field changes.
        $GLOBALS['wp_stub_post_meta'][2]['notes'] = 'Written by hand';
        $GLOBALS['wp_stub_post_meta'][1]['notes'] = 'New backstage';

        expect($this->translator->status($this->source, 'fr'))->toBe(Status::Translated);
        expect($this->translator->translate($this->source, $this->language, ($this->segments)()))->toBe(Outcome::UpToDate);

        // A field that is translated again changes the status, and the owned field is still not touched.
        $GLOBALS['wp_stub_post_meta'][1]['client'] = 'Globex';
        $this->engine->calls = [];

        expect($this->translator->status($this->source, 'fr'))->toBe(Status::Outdated);
        expect($this->translator->translate($this->source, $this->language, ($this->segments)()))->toBe(Outcome::Updated);
        expect($GLOBALS['wp_stub_post_meta'][2]['client'])->toBe('[fr] Globex');
        expect($GLOBALS['wp_stub_post_meta'][2]['notes'])->toBe('Written by hand');
        expect(json_encode($this->engine->calls))->not->toContain('backstage');
        expect($this->translator->status($this->source, 'fr'))->toBe(Status::Translated);
    });

    it('puts back an owned field that does not exist yet as it was, when Polylang copied the source', function () {
        $GLOBALS['wp_stub_insert_post'] = 2;
        contentPost(2, '[fr] Title', 'Body', '[fr] Short');
        $this->translator->translate($this->source, $this->language, ($this->segments)());
        delete_post_meta(2, 'notes');
        $GLOBALS['wp_stub_post_meta'][1]['client'] = 'Globex';

        $this->translator->translate($this->source, $this->language, ($this->segments)());

        expect($GLOBALS['wp_stub_post_meta'][2])->not->toHaveKey('notes');
    });
});

describe('translate once, on a term', function () {
    beforeEach(function () {
        $this->source = termFixture(5, 'Gardens', '', 0, 'genre');
        termFixture(100, '[fr] Gardens', '', 0, 'genre');
        $this->multilingual->languageOf[5] = 'en';
        $this->multilingual->nextTerm = 100;
        $GLOBALS['wp_stub_term_meta'][5] = ['strapline' => 'Cool', 'blurb' => 'About', 'colour' => 'red'];
        $this->translator = new TermTranslator($this->multilingual, $this->multilingual, PostFields::ofTerms(declaredFields()));
        $this->multilingual->onCopyTerm = static function (WP_Term $from, WP_Term $to): void {
            foreach (['blurb', 'strapline', 'colour'] as $key) {
                update_term_meta($to->term_id, $key, get_term_meta($from->term_id, $key, true));
            }
        };
    });

    it('translates the field once, and the translation owns it', function () {
        $outcome = $this->translator->translate($this->source, $this->language, ($this->segments)());
        $meta = $GLOBALS['wp_stub_term_meta'][100];

        expect($outcome)->toBe(Outcome::Created);
        expect($meta['strapline'])->toBe('[fr] Cool');
        expect($meta['blurb'])->toBe('[fr] About');
        expect($meta[ContentMeta::FIELDS])->toBe('["strapline"]');

        $GLOBALS['wp_stub_term_meta'][100]['blurb'] = 'Hand';
        $GLOBALS['wp_stub_term_meta'][5]['blurb'] = 'New about';

        expect($this->translator->status($this->source, 'fr'))->toBe(Status::Translated);

        $GLOBALS['wp_stub_term_meta'][5]['strapline'] = 'Cooler';

        expect($this->translator->status($this->source, 'fr'))->toBe(Status::Outdated);
        expect($this->translator->translate($this->source, $this->language, ($this->segments)()))->toBe(Outcome::Updated);
        expect($GLOBALS['wp_stub_term_meta'][100]['strapline'])->toBe('[fr] Cooler');
        expect($GLOBALS['wp_stub_term_meta'][100]['blurb'])->toBe('Hand');
    });
});

describe('PostFields with declarations', function () {
    beforeEach(function () {
        $this->post = new WP_Post();
        $this->post->ID = 1;
        $this->post->post_type = 'project';
    });

    it('takes the modes from the declarations, and the declaration wins over Polylang', function () {
        add_filter('pll_post_metas_to_export', static fn(array $keys): array => [...$keys, 'client' => ['a' => 1], 'year' => true, 'internal' => true, 'other' => true]);
        add_filter('pll_post_meta_encodings', static fn(array $keys): array => [...$keys, 'client' => 'json']);
        $fields = new PostFields($this->acf, declared: declaredFields());

        expect($fields->rules($this->post))->toBe([
            // The paths and the encoding of the file are kept.
            'client' => ['paths' => ['a' => 1], 'encoding' => 'json', 'once' => false],
            // Polylang only: the fallback.
            'other' => ['paths' => true, 'encoding' => '', 'once' => false],
            'notes' => ['paths' => true, 'encoding' => '', 'once' => true],
        ]);
        expect($fields->tracked($this->post))->toBe(['client', 'other']);
        expect($fields->owned($this->post))->toBe(['notes']);
    });

    it('takes the ACF fields with a mode: translate, translate once, and the others are not translated', function () {
        add_filter('pll_post_metas_to_export', static fn(array $keys): array => [...$keys, 'copied' => ['x' => 1]]);
        $GLOBALS['wp_stub_post_meta'][1] = ['faq' => '2', 'sections' => ['quote']];
        $fields = new PostFields(new AcfFields(
            static fn(): array => [['key' => 'g']],
            static fn(): array => [
                ['name' => 'lead', 'type' => 'text', 'translation' => 'translate-once'],
                ['name' => 'copied', 'type' => 'text', 'translation' => 'copy'],
                ['name' => 'cta', 'type' => 'link', 'translation' => 'translate'],
                ['name' => 'faq', 'type' => 'repeater', 'translation' => 'translate', 'sub_fields' => [
                    ['name' => 'question', 'type' => 'text', 'translation' => 'translate'],
                ]],
                ['name' => 'sections', 'type' => 'flexible_content', 'translation' => 'translate-once', 'layouts' => [
                    ['name' => 'quote', 'sub_fields' => [['name' => 'quote', 'type' => 'text', 'translation' => 'translate-once']]],
                ]],
            ],
        ));

        $rules = $fields->rules($this->post);

        expect(array_keys($rules))->toBe(['lead', 'cta', 'faq_0_question', 'faq_1_question', 'sections_0_quote']);
        expect($rules['lead']['once'])->toBeTrue();
        expect($rules['cta']['paths'])->toBe(['title' => true]);
        expect($rules['faq_0_question']['once'])->toBeFalse();
        expect($rules['sections_0_quote']['once'])->toBeTrue();
        // The structure of the flexible content is owned too: Polylang copies it again each time.
        expect($fields->owned($this->post))->toBe(['lead', 'sections_0_quote', 'sections']);
    });

    it('does not translate the owned fields when the translation exists', function () {
        $GLOBALS['wp_stub_post_meta'][1] = ['client' => 'Acme', 'notes' => 'Backstage'];
        $fields = new PostFields($this->acf, declared: declaredFields());
        $segments = new SegmentTranslator(
            new TranslationMemory($this->directory),
            new RecordingTranslator(),
            $this->language,
            Budget::unlimited(),
        );

        expect($fields->translate($this->post, $segments, true))->toBe(['client' => '[fr] Acme', 'notes' => '[fr] Backstage']);
        expect($fields->translate($this->post, $segments, false))->toBe(['client' => '[fr] Acme']);
    });

    it('declares a post meta of another post type with no effect', function () {
        $this->post->post_type = 'page';

        expect(new PostFields($this->acf, declared: declaredFields())->rules($this->post))->toBe([]);
    });

    it('has the rules of the terms with the term meta', function () {
        $term = new WP_Term();
        $term->taxonomy = 'genre';

        expect(array_keys(PostFields::ofTerms(declaredFields())->rules($term)))->toBe(['blurb', 'strapline']);
        expect(array_keys(PostFields::ofPosts(declaredFields())->rules($this->post)))->toBe(['client', 'notes']);
    });

    it('puts aside and puts back the meta of a post and of a term', function () {
        $GLOBALS['wp_stub_post_meta'][3] = ['a' => 'one', 'b' => ''];
        $GLOBALS['wp_stub_term_meta'][4] = ['a' => 'two'];
        $post = new PostFields();
        $term = PostFields::ofTerms();

        $postSnapshot = $post->snapshot(3, ['a', 'b', 'c']);
        $termSnapshot = $term->snapshot(4, ['a', 'c']);

        expect($postSnapshot)->toBe(['a' => 'one', 'b' => null, 'c' => null]);
        expect($termSnapshot)->toBe(['a' => 'two', 'c' => null]);

        $GLOBALS['wp_stub_post_meta'][3] = ['a' => 'changed', 'b' => 'new', 'c' => 'new'];
        $GLOBALS['wp_stub_term_meta'][4] = ['a' => 'changed', 'c' => 'new'];
        $post->restore(3, $postSnapshot);
        $term->restore(4, $termSnapshot);

        expect($GLOBALS['wp_stub_post_meta'][3])->toBe(['a' => 'one']);
        expect($GLOBALS['wp_stub_term_meta'][4])->toBe(['a' => 'two']);
        expect(new OwnedMeta()->snapshot(3, ['a']))->toBe(['a' => 'one']);
    });

    it('puts aside the rows of a structure, and deletes the rows that were added, for a post and a term', function () {
        foreach (['post' => 'wp_stub_post_meta', 'term' => 'wp_stub_term_meta'] as $type => $store) {
            $GLOBALS[$store][5] = ['blocks' => ['text'], 'blocks_0_body' => 'Mine', 'blocks_10_body' => 'Ten', 'blocks_x' => 'Not a row', 'blocksfoo_1_a' => 'No'];
            $meta = new OwnedMeta($type);

            $snapshot = $meta->snapshot(5, ['blocks']);

            expect($snapshot)->toBe(['blocks' => ['text'], 'blocks_0_body' => 'Mine', 'blocks_10_body' => 'Ten']);

            $GLOBALS[$store][5] = ['blocks' => ['text', 'text'], 'blocks_0_body' => 'Changed', 'blocks_1_body' => 'Added', 'blocks_x' => 'Not a row'];
            $meta->restore(5, $snapshot, ['blocks']);

            expect($GLOBALS[$store][5])->toBe(['blocks' => ['text'], 'blocks_0_body' => 'Mine', 'blocks_x' => 'Not a row', 'blocks_10_body' => 'Ten']);
        }
        expect(new OwnedMeta()->snapshot(5, []))->toBe([]);
    });
});

describe('AcfFields modes', function () {
    beforeEach(function () {
        $this->post = acfPost(1);
        $GLOBALS['wp_stub_post_meta'][1] = ['faq' => '1', 'sections' => ['quote', 'picture']];
        $this->fields = new AcfFields(static fn(): array => [['key' => 'g']], static fn(): array => [
            ['name' => 'a', 'type' => 'text', 'translation' => 'translate', 'wpml_cf_preferences' => 1],
            ['name' => 'b', 'type' => 'text', 'wpml_cf_preferences' => 3],
            ['name' => 'c', 'type' => 'text', 'translation' => 'nonsense'],
            ['name' => 'd', 'type' => 'text', 'translation' => TranslationMode::Ignore],
            ['name' => 'e', 'type' => 'link', 'translation' => 'translate-once'],
            ['name' => 'photo', 'type' => 'image', 'translation' => 'copy'],
            ['name' => 'faq', 'type' => 'repeater', 'translation' => 'translate', 'sub_fields' => [
                ['name' => 'question', 'type' => 'text', 'translation' => 'translate'],
                ['name' => 'icon', 'type' => 'image', 'translation' => 'copy'],
                ['name' => 'once', 'type' => 'text', 'translation' => 'copy-once'],
                ['name' => 'plain', 'type' => 'text'],
                ['name' => 'muted', 'type' => 'text', 'translation' => 'ignore'],
            ]],
            ['name' => 'sections', 'type' => 'flexible_content', 'translation' => 'translate-once', 'layouts' => [
                ['name' => 'quote', 'sub_fields' => [
                    ['name' => 'quote', 'type' => 'text', 'translation' => 'translate-once'],
                    ['name' => 'by', 'type' => 'text'],
                ]],
                ['name' => 'picture', 'sub_fields' => [['name' => 'file', 'type' => 'image', 'translation' => 'copy']]],
            ]],
        ]);
    });

    it('gives the mode of each field: the setting first, then the WPML preference', function () {
        $modes = [];

        foreach ($this->fields->modes($this->post) as $field) {
            $modes[$field->key] = [$field->mode->value, $field->container, $field->row];
        }

        expect($modes)->toBe([
            'a' => ['translate', false, false],
            'b' => ['copy-once', false, false],
            'd' => ['ignore', false, false],
            'e' => ['translate-once', false, false],
            'photo' => ['copy', false, false],
            'faq' => ['translate', true, false],
            'faq_0_question' => ['translate', false, true],
            'faq_0_icon' => ['copy', false, true],
            'faq_0_once' => ['copy-once', false, true],
            // No mode: it goes with the structure.
            'faq_0_plain' => ['copy', false, true],
            'faq_0_muted' => ['ignore', false, true],
            'sections' => ['translate-once', true, false],
            'sections_0_quote' => ['translate-once', false, true],
            'sections_0_by' => ['copy-once', false, true],
            // A copy in the rows of a structure that the translation owns is owned too.
            'sections_1_file' => ['copy-once', false, true],
        ]);
        expect($this->fields->modes($this->post)[3])->toEqual(new FieldMode('e', TranslationMode::TranslateOnce, ['title' => true]));
        expect($this->fields->keys($this->post))->toBe(['a', 'e', 'faq_0_question', 'sections_0_quote']);
    });

    it('copies the rows that are copied, the structure, and the references, when it creates a translation', function () {
        $GLOBALS['wp_stub_post_meta'][1] += [
            'faq_0_question' => 'Why?',
            'faq_0_icon' => '12',
            'faq_0_once' => 'Once',
            '_faq_0_icon' => 'field_icon',
            'sections_1_file' => '13',
            'sections_0_quote' => 'Quote',
            'b' => 'Source b',
            'photo' => '14',
        ];
        $GLOBALS['wp_stub_post_meta'][2] = ['faq_0_icon' => 'stale', 'faq_0_question' => 'Stale'];

        // The question of the row is translated. The structure of a mirrored repeater is copied, the owned one too.
        $this->fields->copyReferences($this->post, 2, 'fr', ['faq_0_question'], true);

        expect($GLOBALS['wp_stub_post_meta'][2])->toMatchArray([
            'faq' => '1',
            'faq_0_icon' => '12',
            'faq_0_once' => 'Once',
            '_faq_0_icon' => 'field_icon',
            'sections_1_file' => '13',
            'sections' => ['quote', 'picture'],
            'sections_0_quote' => 'Quote',
            'faq_0_question' => 'Stale',
        ]);
        // A field that is not in a row is copied by Polylang.
        expect($GLOBALS['wp_stub_post_meta'][2])->not->toHaveKey('photo');
        expect($GLOBALS['wp_stub_post_meta'][2])->not->toHaveKey('d');
    });

    it('does not write the fields that the translation owns when the translation exists', function () {
        $GLOBALS['wp_stub_post_meta'][1] += ['faq_0_icon' => '12', 'faq_0_once' => 'Once', 'sections_0_quote' => 'Quote', '_sections_0_quote' => 'field_q'];
        $GLOBALS['wp_stub_post_meta'][2] = ['faq_0_once' => 'Mine', 'sections_0_quote' => 'Mine too'];

        $this->fields->copyReferences($this->post, 2, 'fr', [], false);

        expect($GLOBALS['wp_stub_post_meta'][2])->toMatchArray([
            'faq' => '1',
            'faq_0_icon' => '12',
            'faq_0_once' => 'Mine',
            'sections_0_quote' => 'Mine too',
        ]);
        expect($GLOBALS['wp_stub_post_meta'][2])->not->toHaveKey('_sections_0_quote');
    });

    it('gives no mode to a field in a row when its structure is ignored or has no mode', function () {
        $fields = new AcfFields(static fn(): array => [['key' => 'g']], static fn(): array => [
            ['name' => 'skipped', 'type' => 'repeater', 'translation' => 'ignore', 'sub_fields' => [['name' => 'a', 'type' => 'text']]],
            ['name' => 'free', 'type' => 'repeater', 'sub_fields' => [
                ['name' => 'b', 'type' => 'text'],
                ['name' => 'box', 'type' => 'group', 'sub_fields' => [['name' => 'c', 'type' => 'text']]],
            ]],
        ]);
        $GLOBALS['wp_stub_post_meta'][1] = ['skipped' => '1', 'free' => '1'];

        // Only the ignored structure has a mode. Nothing says what to do with the other one.
        expect(array_map(static fn(FieldMode $field): string => $field->key, $fields->modes($this->post)))->toBe(['skipped']);
    });

    it('gives a field in a group the mode of the group, when the field has none of its own', function () {
        $fields = new AcfFields(static fn(): array => [['key' => 'g']], static fn(): array => [
            ['name' => 'hero', 'type' => 'group', 'translation' => 'translate', 'sub_fields' => [
                ['name' => 'title', 'type' => 'text'],
                ['name' => 'code', 'type' => 'text', 'translation' => 'copy'],
                ['name' => 'note', 'type' => 'text', 'translation' => 'ignore'],
            ]],
            ['name' => 'plain', 'type' => 'group', 'sub_fields' => [['name' => 'free', 'type' => 'text']]],
        ]);

        $modes = [];

        foreach ($fields->modes($this->post) as $field) {
            $modes[$field->key] = $field->mode;
        }

        // The group has the reference, and its fields have their mode, or the one of the group. Ignore stays ignore.
        expect($modes)->toBe([
            'hero' => TranslationMode::Copy,
            'hero_title' => TranslationMode::Translate,
            'hero_code' => TranslationMode::Copy,
            'hero_note' => TranslationMode::Ignore,
        ]);
    });

    it('deletes the copy of a row field that is empty in the source', function () {
        $GLOBALS['wp_stub_post_meta'][1]['faq_0_icon'] = '';
        $GLOBALS['wp_stub_post_meta'][2] = ['faq_0_icon' => '12'];

        $this->fields->copyReferences($this->post, 2, 'fr', [], true);

        expect($GLOBALS['wp_stub_post_meta'][2])->not->toHaveKey('faq_0_icon');
    });
});

describe('translate once, on the structure of a flexible content', function () {
    beforeEach(function () {
        $this->source = contentPost(1, 'Title', 'Body', 'Short');
        $this->source->post_type = 'project';
        // ACF Pro: the layout names in the field, and each sub field in <field>_<row>_<name>.
        $GLOBALS['wp_stub_post_meta'][1] = [
            'client' => 'Acme',
            'blocks' => ['text', 'quote'],
            'blocks_0_body' => 'Hello',
            'blocks_1_quote' => 'Light',
            'blocks_1_author' => 'Ansel',
            '_blocks' => 'field_blocks',
            'hero' => '',
            '_hero' => 'field_hero',
            'hero_title' => 'Welcome',
            '_hero_title' => 'field_hero_title',
        ];
        $this->multilingual->languageOf[1] = 'en';
        $acf = new AcfFields(static fn(): array => [['key' => 'g']], static fn(): array => [
            ['name' => 'blocks', 'type' => 'flexible_content', 'translation' => 'translate-once', 'layouts' => [
                ['name' => 'text', 'sub_fields' => [['name' => 'body', 'type' => 'wysiwyg', 'translation' => 'translate']]],
                ['name' => 'quote', 'sub_fields' => [
                    ['name' => 'quote', 'type' => 'textarea', 'translation' => 'translate'],
                    ['name' => 'author', 'type' => 'text', 'translation' => 'copy'],
                ]],
            ]],
            ['name' => 'hero', 'type' => 'group', 'sub_fields' => [['name' => 'title', 'type' => 'text', 'translation' => 'translate']]],
        ]);
        $this->translator = new ContentTranslator(
            new TranslationConfig(source: 'en', languages: ['fr' => ['locale' => 'fr_FR']]),
            $this->multilingual,
            $this->multilingual,
            new PostContent(new BlockSegmenter(static fn(): array => []), static fn(): array => [], static fn(): string => ''),
            new PostFields($acf, declared: declaredFields()),
        );
        // Polylang copies each public meta of the source, the rows of a flexible content too, and deletes the meta
        // of the translation that the source does not have (see PLL_Sync_Metas::copy()).
        $this->multilingual->onCopyPost = static function (WP_Post $from, WP_Post $to): void {
            $source = $GLOBALS['wp_stub_post_meta'][$from->ID];
            $target = $GLOBALS['wp_stub_post_meta'][$to->ID] ?? [];

            foreach (array_keys($source + $target) as $key) {
                if (str_starts_with((string) $key, '_')) {
                    continue;
                }

                if (isset($source[$key])) {
                    update_post_meta($to->ID, (string) $key, $source[$key]);
                } else {
                    delete_post_meta($to->ID, (string) $key);
                }
            }
        };
        $GLOBALS['wp_stub_insert_post'] = 2;
        contentPost(2, '[fr] Title', 'Body', '[fr] Short');
    });

    it('translates the rows and copies the references of the group and of the fields when it creates the translation', function () {
        $this->translator->translate($this->source, $this->language, ($this->segments)());
        $meta = $GLOBALS['wp_stub_post_meta'][2];

        expect($meta['blocks'])->toBe(['text', 'quote']);
        expect($meta['blocks_0_body'])->toBe('[fr] Hello');
        expect($meta['blocks_1_quote'])->toBe('[fr] Light');
        expect($meta['blocks_1_author'])->toBe('Ansel');
        expect($meta['hero_title'])->toBe('[fr] Welcome');
        expect($meta['_hero'])->toBe('field_hero');
        expect($meta['_hero_title'])->toBe('field_hero_title');
        expect($meta['_blocks'])->toBe('field_blocks');
    });

    it('keeps the structure and the rows of the translation when a person changed them and the source changes', function () {
        $this->translator->translate($this->source, $this->language, ($this->segments)());

        // A person reorders the layouts of the translation, and writes in a row.
        $GLOBALS['wp_stub_post_meta'][2]['blocks'] = ['quote', 'text'];
        $GLOBALS['wp_stub_post_meta'][2]['blocks_0_quote'] = 'Licht';
        $GLOBALS['wp_stub_post_meta'][2]['blocks_1_body'] = 'Hallo';
        unset($GLOBALS['wp_stub_post_meta'][2]['blocks_0_body'], $GLOBALS['wp_stub_post_meta'][2]['blocks_1_quote']);
        // The source reorders its layouts and changes a text, and a translated field of the post changes.
        $GLOBALS['wp_stub_post_meta'][1]['blocks'] = ['quote', 'text', 'text'];
        $GLOBALS['wp_stub_post_meta'][1]['blocks_0_quote'] = 'New light';
        $GLOBALS['wp_stub_post_meta'][1]['blocks_1_body'] = 'New hello';
        $GLOBALS['wp_stub_post_meta'][1]['client'] = 'Globex';

        expect($this->translator->translate($this->source, $this->language, ($this->segments)()))->toBe(Outcome::Updated);

        $meta = $GLOBALS['wp_stub_post_meta'][2];

        expect($meta['client'])->toBe('[fr] Globex');
        expect($meta['blocks'])->toBe(['quote', 'text']);
        expect($meta['blocks_0_quote'])->toBe('Licht');
        expect($meta['blocks_1_body'])->toBe('Hallo');
        expect($meta)->not->toHaveKey('blocks_2_body');
        expect($meta['blocks_1_author'])->toBe('Ansel');
    });

    it('puts back the rows of a translation that Polylang deleted or changed, and deletes the ones that it added', function () {
        $this->translator->translate($this->source, $this->language, ($this->segments)());
        // The translation has a layout that the source does not have, and the source has a row that the translation does not.
        $GLOBALS['wp_stub_post_meta'][2]['blocks'] = ['quote'];
        $GLOBALS['wp_stub_post_meta'][2]['blocks_0_quote'] = 'Licht';
        unset($GLOBALS['wp_stub_post_meta'][2]['blocks_0_body'], $GLOBALS['wp_stub_post_meta'][2]['blocks_1_quote'], $GLOBALS['wp_stub_post_meta'][2]['blocks_1_author']);
        $GLOBALS['wp_stub_post_meta'][1]['client'] = 'Globex';

        $this->translator->translate($this->source, $this->language, ($this->segments)());
        $meta = $GLOBALS['wp_stub_post_meta'][2];

        expect($meta['blocks'])->toBe(['quote']);
        expect($meta['blocks_0_quote'])->toBe('Licht');
        expect(array_values(array_filter(array_keys($meta), static fn(string $key): bool => str_starts_with($key, 'blocks_'))))->toBe(['blocks_0_quote']);
    });

    it('owns the structure of the flexible content, and the group that is copied once', function () {
        $fields = new PostFields(new AcfFields(static fn(): array => [['key' => 'g']], static fn(): array => [
            ['name' => 'blocks', 'type' => 'flexible_content', 'translation' => 'copy-once', 'layouts' => []],
            ['name' => 'hero', 'type' => 'group', 'translation' => 'copy-once', 'sub_fields' => [['name' => 'image', 'type' => 'image', 'translation' => 'copy-once']]],
        ]), declared: declaredFields());

        expect($fields->owned($this->source))->toBe(['notes', 'blocks', 'hero', 'hero_image']);
    });
});
