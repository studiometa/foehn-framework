<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Content\AcfFields;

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
        expect($asked[0])->toBe(['post_type' => 'project']);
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
