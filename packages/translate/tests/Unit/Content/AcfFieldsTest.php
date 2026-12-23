<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Content\AcfFields;
use Studiometa\Foehn\Translate\Content\ReferencedFields;

/**
 * @param array<int, array<string, mixed>> $fields
 */
function acfFields(array $fields): AcfFields
{
    return new AcfFields(static fn(): array => [['key' => 'group_1']], static fn(): array => $fields);
}

function acfPost(int $id = 1): WP_Post
{
    $post = new WP_Post();
    $post->ID = $id;
    $post->post_type = 'project';

    return $post;
}

beforeEach(function () {
    wp_stub_reset();
    $GLOBALS['wp_stub_posts'] = [];
    $GLOBALS['wp_stub_post_meta'] = [];
});

describe('AcfFields', function () {
    it('gives the fields whose WPML preference is translate', function () {
        $fields = acfFields([
            ['name' => 'location', 'type' => 'text', 'wpml_cf_preferences' => 2],
            ['name' => 'camera', 'type' => 'text', 'wpml_cf_preferences' => 1],
            ['name' => 'year', 'type' => 'number'],
            ['name' => '', 'type' => 'text', 'wpml_cf_preferences' => 2],
            ['name' => 'quote', 'type' => 'wysiwyg', 'wpml_cf_preferences' => '2'],
        ]);

        expect($fields->keys(acfPost()))->toBe(['location', 'quote']);
    });

    it('gives the fields that the post has a value of, outside the field groups of the post', function () {
        $GLOBALS['wp_stub_post_meta'][1] = [
            'location' => 'Somewhere',
            '_location' => 'field_location',
            'story' => 'Once upon a time.',
            '_story' => 'field_story',
            'old' => 'A field that no longer exists.',
            '_old' => 'field_old',
            'plain' => 'A meta that is not a field.',
        ];
        $known = [
            'field_location' => ['name' => 'location', 'type' => 'text', 'wpml_cf_preferences' => 2],
            'field_story' => ['name' => 'story', 'type' => 'wysiwyg', 'wpml_cf_preferences' => 2],
        ];
        $fields = new AcfFields(
            static fn(): array => [['key' => 'group_1']],
            static fn(): array => [$known['field_location']],
            new ReferencedFields(static fn(string $key): ?array => $known[$key] ?? null),
        );

        expect($fields->keys(acfPost()))->toBe(['location', 'story']);
    });

    it('prefixes the sub fields of a group with the name of the group', function () {
        $fields = acfFields([
            ['name' => 'credits', 'type' => 'group', 'sub_fields' => [
                ['name' => 'author', 'type' => 'text', 'wpml_cf_preferences' => 2],
                ['name' => 'year', 'type' => 'text'],
            ]],
        ]);

        expect($fields->keys(acfPost()))->toBe(['credits_author']);
    });

    it('gives one key per row of a repeater', function () {
        $GLOBALS['wp_stub_post_meta'][1]['testimonials'] = '2';
        $fields = acfFields([
            ['name' => 'testimonials', 'type' => 'repeater', 'sub_fields' => [
                ['name' => 'author_role', 'type' => 'text', 'wpml_cf_preferences' => 2],
                ['name' => 'author', 'type' => 'text'],
            ]],
            ['name' => 'empty', 'type' => 'repeater', 'sub_fields' => [
                ['name' => 'label', 'type' => 'text', 'wpml_cf_preferences' => 2],
            ]],
        ]);

        expect($fields->keys(acfPost()))->toBe(['testimonials_0_author_role', 'testimonials_1_author_role']);
    });

    it('gives the keys of the layout of each row of a flexible content', function () {
        $GLOBALS['wp_stub_post_meta'][1]['sections'] = ['text', 'image', 'unknown', 'text'];
        $fields = acfFields([
            ['name' => 'sections', 'type' => 'flexible_content', 'layouts' => [
                ['name' => 'text', 'sub_fields' => [['name' => 'body', 'type' => 'wysiwyg', 'wpml_cf_preferences' => 2]]],
                ['name' => 'image', 'sub_fields' => [['name' => 'caption', 'type' => 'text', 'wpml_cf_preferences' => 2]]],
                ['name' => 'broken'],
            ]],
            ['name' => 'no_rows', 'type' => 'flexible_content'],
        ]);

        expect($fields->keys(acfPost()))->toBe(['sections_0_body', 'sections_1_caption', 'sections_3_body']);
    });

    it('reads the layouts as ACF Pro stores them: the layout names in the meta of the field, never a row count', function () {
        // ACF Pro saves `['text', 'image']` in `sections` and each sub field in `sections_<row>_<name>`.
        $GLOBALS['wp_stub_post_meta'][1]['sections'] = 2;
        $fields = acfFields([
            ['name' => 'sections', 'type' => 'flexible_content', 'layouts' => [
                ['name' => 'text', 'sub_fields' => [['name' => 'body', 'type' => 'wysiwyg', 'wpml_cf_preferences' => 2]]],
            ]],
        ]);

        expect($fields->keys(acfPost()))->toBe([]);
    });

    it('gives a group the mode of a copy, to copy its reference, and only when a sub field has a mode', function () {
        $GLOBALS['wp_stub_post_meta'][1] = ['credits' => '', 'plain' => ''];
        $fields = acfFields([
            ['name' => 'credits', 'type' => 'group', 'sub_fields' => [['name' => 'author', 'type' => 'text', 'translation' => 'translate']]],
            ['name' => 'plain', 'type' => 'group', 'sub_fields' => [['name' => 'note', 'type' => 'text']]],
            ['name' => 'muted', 'type' => 'group', 'translation' => 'ignore', 'sub_fields' => [['name' => 'note', 'type' => 'text', 'translation' => 'copy']]],
            ['name' => 'once', 'type' => 'group', 'translation' => 'copy-once', 'sub_fields' => [['name' => 'note', 'type' => 'text', 'translation' => 'copy-once']]],
        ]);

        $modes = [];

        foreach ($fields->modes(acfPost()) as $field) {
            $modes[$field->key] = $field->mode->value;
        }

        expect($modes)->toBe([
            'credits' => 'copy',
            'credits_author' => 'translate',
            'muted_note' => 'copy',
            'once' => 'copy-once',
            'once_note' => 'copy-once',
        ]);
        expect($fields->keys(acfPost()))->toBe(['credits_author']);
    });

    it('copies the reference of a group, as ACF Pro stores it, so that ACF reads the group in the translation', function () {
        // ACF Pro: an empty value for the group, a reference for the group and for each sub field.
        $GLOBALS['wp_stub_post_meta'][1] = [
            'hero' => '',
            '_hero' => 'field_hero',
            'hero_title' => 'Welcome',
            '_hero_title' => 'field_hero_title',
        ];
        $GLOBALS['wp_stub_post_meta'][2] = ['hero_title' => 'Willkommen'];
        $fields = acfFields([
            ['name' => 'hero', 'type' => 'group', 'sub_fields' => [['name' => 'title', 'type' => 'text', 'translation' => 'translate']]],
        ]);

        $fields->copyReferences(acfPost(), 2, 'de', ['hero_title'], true);

        expect($GLOBALS['wp_stub_post_meta'][2])->toMatchArray([
            '_hero' => 'field_hero',
            '_hero_title' => 'field_hero_title',
            'hero_title' => 'Willkommen',
        ]);
    });

    it('owns the text of the rows of a structure that the translation owns, even a field that says translate', function () {
        $GLOBALS['wp_stub_post_meta'][1] = ['blocks' => ['text', 'quote', 'text']];
        $fields = acfFields([
            ['name' => 'blocks', 'type' => 'flexible_content', 'translation' => 'translate-once', 'layouts' => [
                ['name' => 'text', 'sub_fields' => [['name' => 'body', 'type' => 'wysiwyg', 'translation' => 'translate']]],
                ['name' => 'quote', 'sub_fields' => [
                    ['name' => 'quote', 'type' => 'textarea', 'translation' => 'translate'],
                    ['name' => 'author', 'type' => 'text', 'translation' => 'copy'],
                    ['name' => 'inner', 'type' => 'group', 'sub_fields' => [['name' => 'note', 'type' => 'text', 'translation' => 'translate']]],
                    ['name' => 'muted', 'type' => 'text', 'translation' => 'ignore'],
                ]],
            ]],
        ]);

        $modes = [];

        foreach ($fields->modes(acfPost()) as $field) {
            $modes[$field->key] = $field->mode->value;
        }

        expect($modes)->toBe([
            'blocks' => 'translate-once',
            'blocks_0_body' => 'translate-once',
            'blocks_1_quote' => 'translate-once',
            'blocks_1_author' => 'copy-once',
            'blocks_1_inner' => 'copy-once',
            'blocks_1_inner_note' => 'translate-once',
            'blocks_1_muted' => 'ignore',
            'blocks_2_body' => 'translate-once',
        ]);
    });

    it('copies the disabled and renamed layouts of a flexible content, and removes them when the source has none', function () {
        $GLOBALS['wp_stub_post_meta'][1] = [
            'blocks' => ['text'],
            '_blocks_layout_meta' => ['disabled' => [0], 'renamed' => []],
            'faq' => '1',
        ];
        $GLOBALS['wp_stub_post_meta'][2] = ['_faq_layout_meta' => ['stale' => true]];
        $fields = acfFields([
            ['name' => 'blocks', 'type' => 'flexible_content', 'translation' => 'translate', 'layouts' => [['name' => 'text', 'sub_fields' => []]]],
            ['name' => 'faq', 'type' => 'repeater', 'translation' => 'translate', 'sub_fields' => []],
        ]);

        $fields->copyReferences(acfPost(), 2, 'de', [], true);

        expect($GLOBALS['wp_stub_post_meta'][2]['_blocks_layout_meta'])->toBe(['disabled' => [0], 'renamed' => []]);
        expect($GLOBALS['wp_stub_post_meta'][2])->not->toHaveKey('_faq_layout_meta');
    });

    it('gives nothing without a field group', function () {
        $fields = new AcfFields(static fn(): array => [], static fn(): array => [['name' => 'a', 'type' => 'text', 'wpml_cf_preferences' => 2]]);

        expect($fields->keys(acfPost()))->toBe([]);
    });

    it('reads the groups of the post type, and the fields of a group', function () {
        $asked = [];
        $fields = new AcfFields(
            static function (array $filter) use (&$asked): array {
                $asked[] = $filter;

                return [['key' => 'group_a'], ['key' => 'group_b']];
            },
            static fn(array $group): array => [['name' => $group['key'], 'type' => 'text', 'wpml_cf_preferences' => 2]],
        );

        expect($fields->keys(acfPost()))->toBe(['group_a', 'group_b']);
        expect($asked[0])->toMatchArray(['post_id' => 1, 'post_type' => 'project']);
    });

    it('gives the ID and the template of the post, so that a group placed by a template is found', function () {
        $GLOBALS['wp_stub_post_meta'][7]['_wp_page_template'] = 'templates/landing.php';
        $asked = [];
        $fields = new AcfFields(
            static function (array $filter) use (&$asked): array {
                $asked[] = $filter;

                return [];
            },
            static fn(): array => [],
        );

        $fields->keys(acfPost(7));
        $fields->keys(acfPost(8));

        expect($asked[0])->toMatchArray(['post_id' => 7, 'page_template' => 'templates/landing.php']);
        expect($asked[1])->toMatchArray(['post_id' => 8]);
        expect($asked[1])->not->toHaveKey('page_template');
    });

    it('reads the ACF functions when no closure is given', function () {
        $GLOBALS['acf_stub_groups'] = [['key' => 'group_1']];
        $GLOBALS['acf_stub_fields'] = [['name' => 'location', 'type' => 'text', 'wpml_cf_preferences' => 2]];

        expect((new AcfFields())->keys(acfPost()))->toBe(['location']);

        unset($GLOBALS['acf_stub_groups'], $GLOBALS['acf_stub_fields']);
    });

    it('takes the translated fields out of the meta that Polylang synchronizes, and only then', function () {
        $GLOBALS['wp_stub_posts'][1] = acfPost();
        $fields = new AcfFields(
            static fn(): array => [['key' => 'g']],
            static fn(): array => [['name' => 'location', 'type' => 'text', 'wpml_cf_preferences' => 2]],
        );

        expect($fields->excludeFromSync(['location', 'camera'], true, 1))->toBe(['camera']);
        expect($fields->excludeFromSync(['location', 'camera'], false, 1))->toBe(['location', 'camera']);
        expect($fields->excludeFromSync(['location', 'camera'], true))->toBe(['location', 'camera']);
        expect($fields->excludeFromSync(['location'], true, 99))->toBe(['location']);
    });
});
