<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Content\AcfFields;
use Studiometa\Foehn\Translate\Content\PostFields;
use Studiometa\Foehn\Translate\Content\SegmentTranslator;
use Studiometa\Foehn\Translate\Format;
use Studiometa\Foehn\Translate\Memory\TranslationMemory;
use Studiometa\Foehn\Translate\Run\Budget;
use Studiometa\Foehn\Translate\Tests\Support\RecordingTranslator;

beforeEach(function () {
    wp_stub_reset();
    $GLOBALS['wp_stub_post_meta'] = [];
    $this->directory = translateTempDirectory();
    $this->recorder = new RecordingTranslator();
    $this->segments = new SegmentTranslator(
        new TranslationMemory($this->directory),
        $this->recorder,
        new TargetLanguage('de', 'de_DE', 'en-de', 'fake'),
        Budget::unlimited(),
    );
    $this->post = new WP_Post();
    $this->post->ID = 1;
    $this->post->post_type = 'project';
    $this->declare = function (array $keys, array $encodings = []): void {
        add_filter('pll_post_metas_to_export', static fn(array $value): array => [...$value, ...$keys]);
        add_filter('pll_post_meta_encodings', static fn(array $value): array => [...$value, ...$encodings]);
    };
    $this->fields = new PostFields(new AcfFields(static fn(): array => [], static fn(): array => []));
});

afterEach(function () {
    translateRemoveDirectory($this->directory);
});

describe('PostFields', function () {
    it('reads the keys, the sub keys and the encodings that Polylang gives', function () {
        ($this->declare)(['location' => 1, 'credits' => ['author' => 1]], ['credits' => 'json']);

        expect($this->fields->rules($this->post))->toBe([
            'location' => ['paths' => true, 'encoding' => '', 'once' => false],
            'credits' => ['paths' => ['author' => 1], 'encoding' => 'json', 'once' => false],
        ]);
    });

    it('adds the ACF fields that are translated, and keeps the rule of wpml-config.xml', function () {
        ($this->declare)(['location' => ['a' => 1]]);
        $fields = new PostFields(
            new AcfFields(static fn(): array => [['key' => 'g']], static fn(): array => [
                ['name' => 'location', 'type' => 'text', 'wpml_cf_preferences' => 2],
                ['name' => 'client', 'type' => 'text', 'wpml_cf_preferences' => 2],
            ]),
        );

        expect($fields->rules($this->post))->toBe([
            'location' => ['paths' => ['a' => 1], 'encoding' => '', 'once' => false],
            'client' => ['paths' => true, 'encoding' => '', 'once' => false],
        ]);
    });

    it('ignores a filter that does not give arrays', function () {
        add_filter('pll_post_metas_to_export', static fn(): string => 'nope');
        add_filter('pll_post_meta_encodings', static fn(): string => 'nope');

        expect($this->fields->rules($this->post))->toBe([]);
    });

    it('reads the values of keys, without the empty ones, sorted by key', function () {
        $GLOBALS['wp_stub_post_meta'][1] = ['b' => 'two', 'a' => 'one', 'empty' => '', 'list' => []];

        expect($this->fields->values(1, ['b', 'a', 'empty', 'list', 'missing']))->toBe(['a' => 'one', 'b' => 'two']);
    });

    it('translates a string, and decodes its entities for the engine', function () {
        ($this->declare)(['location' => 1, 'client' => 1]);
        $GLOBALS['wp_stub_post_meta'][1] = ['location' => 'Osaka, Japan', 'client' => 'Visitor&#8217;s Bureau'];

        $translated = $this->fields->translate($this->post, $this->segments);

        expect($translated)->toBe(['location' => '[de] Osaka, Japan', 'client' => '[de] Visitor’s Bureau']);
        expect($this->recorder->calls[0][1])->toBe(Format::Text);
    });

    it('translates a value with HTML tags as HTML and keeps its markup', function () {
        ($this->declare)(['press_quote' => 1]);
        $GLOBALS['wp_stub_post_meta'][1] = ['press_quote' => '<p>A <em>great</em> film</p>'];

        $translated = $this->fields->translate($this->post, $this->segments);

        expect($translated)->toBe(['press_quote' => '[de] <p>A <em>great</em> film</p>']);
        expect($this->recorder->calls[0][1])->toBe(Format::Html);
    });

    it('never translates what is not a text', function () {
        ($this->declare)(['a' => 1, 'b' => 1, 'c' => 1, 'd' => 1, 'e' => 1, 'f' => 1, 'g' => 1, 'h' => 1]);
        $GLOBALS['wp_stub_post_meta'][1] = [
            'a' => '2024',
            'b' => 'https://example.com/osaka',
            'c' => 'team@example.com',
            'd' => '   ',
            'e' => 42,
            'f' => '//cdn.example.com/a.jpg',
            'g' => '',
            'h' => 'mailto:team@example.com',
        ];

        expect($this->fields->translate($this->post, $this->segments))->toBe([]);
        expect($this->recorder->calls)->toBe([]);
    });

    it('translates the string leaves of an array, and only the declared sub keys', function () {
        ($this->declare)(['all' => 1, 'some' => ['label' => 1, 'nested' => ['title' => 1]]]);
        $GLOBALS['wp_stub_post_meta'][1] = [
            'all' => ['one' => 'First', 'n' => 3, 'deep' => ['two' => 'Second']],
            'some' => [
                'label' => 'Label',
                'other' => 'Other',
                'nested' => ['title' => 'Title', 'x' => 'X'],
                'flag' => null,
            ],
        ];

        $translated = $this->fields->translate($this->post, $this->segments);

        expect($translated['all'])->toBe(['one' => '[de] First', 'n' => 3, 'deep' => ['two' => '[de] Second']]);
        expect($translated['some'])->toBe([
            'label' => '[de] Label',
            'other' => 'Other',
            'nested' => ['title' => '[de] Title', 'x' => 'X'],
            'flag' => null,
        ]);
    });

    it('takes the sub keys on each row of a list, and leaves a string where an array is declared', function () {
        ($this->declare)(['rows' => ['role' => 1], 'text' => ['role' => 1]]);
        $GLOBALS['wp_stub_post_meta'][1] = [
            'rows' => [['role' => 'Editor', 'name' => 'Ana'], ['role' => 'Director', 'name' => 'Bo']],
            'text' => 'Plain',
        ];

        expect($this->fields->translate($this->post, $this->segments))->toBe([
            'rows' => [['role' => '[de] Editor', 'name' => 'Ana'], ['role' => '[de] Director', 'name' => 'Bo']],
        ]);
    });

    it('translates a value that is encoded as JSON, and encodes it again', function () {
        ($this->declare)(['blob' => ['title' => 1], 'bad' => 1, 'number' => 1, 'unknown' => 1, 'array' => 1], [
            'blob' => 'json',
            'bad' => 'json',
            'number' => 'json',
            'unknown' => 'base64',
            'array' => 'json',
        ]);
        $GLOBALS['wp_stub_post_meta'][1] = [
            'blob' => '{"title":"Héros","url":"https://example.com/a"}',
            'bad' => '{nope',
            'number' => '12',
            'unknown' => 'SGVsbG8=',
            'array' => ['x' => 'Not a string'],
        ];

        expect($this->fields->translate($this->post, $this->segments))->toBe([
            'blob' => '{"title":"[de] Héros","url":"https://example.com/a"}',
        ]);
    });

    it('translates the texts of all the keys in one call of the engine', function () {
        ($this->declare)(['a' => 1, 'b' => 1]);
        $GLOBALS['wp_stub_post_meta'][1] = ['a' => 'Same', 'b' => 'Same'];

        $this->fields->translate($this->post, $this->segments);

        expect($this->recorder->calls)->toHaveCount(1);
        expect($this->recorder->calls[0][0])->toBe(['Same']);
    });

    it('copies the ACF references of the translated and the copied meta, and only a reference', function () {
        add_filter('pll_copy_post_metas', static fn(array $keys): array => [...$keys, 'gallery', 'camera']);
        $GLOBALS['wp_stub_post_meta'][1] = [
            '_location' => 'field_abc',
            '_gallery' => 'field_def',
            '_camera' => 'not a reference',
        ];

        $this->fields->copyReferences($this->post, 2, 'de', ['location']);

        expect($GLOBALS['wp_stub_post_meta'][2])->toBe(['_location' => 'field_abc', '_gallery' => 'field_def']);
    });

    it('copies the value and the reference of an ACF field to translate that was not translated', function () {
        $fields = new PostFields(
            new AcfFields(static fn(): array => [['key' => 'g']], static fn(): array => [
                ['name' => 'location', 'type' => 'text', 'wpml_cf_preferences' => 2],
                ['name' => 'client', 'type' => 'text', 'wpml_cf_preferences' => 2],
                ['name' => 'note', 'type' => 'text', 'wpml_cf_preferences' => 2],
            ]),
        );
        $GLOBALS['wp_stub_post_meta'][1] = [
            'location' => 'Osaka',
            '_location' => 'field_loc',
            'client' => '',
            '_client' => 'field_cli',
            '_note' => 'field_note',
            'note' => 'Translated',
        ];
        $GLOBALS['wp_stub_post_meta'][2] = ['client' => 'Stale', 'note' => 'Übersetzt'];

        $fields->copyReferences($this->post, 2, 'de', ['note']);

        expect($GLOBALS['wp_stub_post_meta'][2])->toEqualCanonicalizing([
            'note' => 'Übersetzt',
            'location' => 'Osaka',
            '_location' => 'field_loc',
            '_client' => 'field_cli',
            '_note' => 'field_note',
        ]);
    });

    it('copies the references of the keys that Polylang builds itself, with the public meta', function () {
        $GLOBALS['polylang'] = (object) ['sync' => (object) ['post_metas' => new class {
            public array $calls = [];

            protected function get_metas_to_copy(int $from, int $to, string $lang, bool $sync = false): array
            {
                $this->calls[] = [$from, $to, $lang, $sync];

                return ['location', '_thumbnail_id', 'extra'];
            }
        }]];
        add_filter('pll_copy_post_metas', static fn(): string => 'not used when Polylang gives the list');
        $GLOBALS['wp_stub_post_meta'][1] = [
            '_location' => 'field_abc',
            '_extra' => 'field_ext',
            '_other' => 'field_oth',
        ];

        $this->fields->copyReferences($this->post, 2, 'de', []);

        expect($GLOBALS['wp_stub_post_meta'][2])->toBe(['_location' => 'field_abc', '_extra' => 'field_ext']);
        expect($GLOBALS['polylang']->sync->post_metas->calls)->toBe([[1, 2, 'de', false]]);
        unset($GLOBALS['polylang']);
    });

    it('copies a field to translate that the engine did not change, and updates it when the source changes', function () {
        ($this->declare)(['code' => 1]);
        $GLOBALS['wp_stub_post_meta'][1] = ['code' => 'ABC-1'];
        $GLOBALS['wp_stub_post_meta'][2] = [];

        $this->fields->copyReferences($this->post, 2, 'de', []);

        expect($GLOBALS['wp_stub_post_meta'][2])->toBe(['code' => 'ABC-1']);

        $GLOBALS['wp_stub_post_meta'][1]['code'] = 'ABC-2';
        $this->fields->copyReferences($this->post, 2, 'de', []);

        expect($GLOBALS['wp_stub_post_meta'][2])->toBe(['code' => 'ABC-2']);
    });

    it('deletes the translated value of a field to translate that is empty in the source', function () {
        ($this->declare)(['location' => 1, 'credits' => 1, 'note' => 1]);
        $GLOBALS['wp_stub_post_meta'][1] = ['location' => '', 'credits' => 'Kept', 'note' => 'Translated'];
        $GLOBALS['wp_stub_post_meta'][2] = ['location' => 'Stale', 'credits' => 'Alt', 'note' => 'Übersetzt'];

        $this->fields->copyReferences($this->post, 2, 'de', ['note']);

        expect($GLOBALS['wp_stub_post_meta'][2])->toBe(['credits' => 'Kept', 'note' => 'Übersetzt']);
    });

    it('copies no reference when the list of Polylang is not an array', function () {
        $GLOBALS['polylang'] = (object) ['sync' => (object) ['post_metas' => new class {
            protected function get_metas_to_copy(): string
            {
                return 'nope';
            }
        }]];
        $GLOBALS['wp_stub_post_meta'][1] = ['_location' => 'field_abc'];

        $this->fields->copyReferences($this->post, 2, 'de', []);

        expect($GLOBALS['wp_stub_post_meta'][2] ?? [])->toBe([]);
        unset($GLOBALS['polylang']);
    });

    it('copies no reference when Polylang gives no key', function () {
        $this->fields->copyReferences($this->post, 2, 'de', []);

        expect($GLOBALS['wp_stub_post_meta'][2] ?? [])->toBe([]);
    });

    it('copies no reference when a filter gives no array', function () {
        add_filter('pll_copy_post_metas', static fn(): string => 'nope');

        $this->fields->copyReferences($this->post, 2, 'de', []);

        expect($GLOBALS['wp_stub_post_meta'][2] ?? [])->toBe([]);
    });
});
