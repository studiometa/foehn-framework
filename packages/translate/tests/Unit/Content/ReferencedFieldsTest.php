<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Content\ReferencedFields;

require_once __DIR__ . '/../../Support/acf-stubs.php';

beforeEach(function () {
    wp_stub_reset();
    $GLOBALS['wp_stub_post_meta'] = [];
});

afterEach(function () {
    unset($GLOBALS['wp_stub_acf_field'], $GLOBALS['wp_stub_acf_field_group']);
});

describe('ReferencedFields', function () {
    it('reads the fields of a field group from ACF, not the sub fields nor the unknown keys', function () {
        $story = ['name' => 'story', 'type' => 'wysiwyg', 'parent' => 'group_1'];
        $GLOBALS['wp_stub_acf_field_group'] = ['group_1' => ['key' => 'group_1']];
        $GLOBALS['wp_stub_acf_field'] = [
            'field_story' => $story,
            'field_sub' => ['name' => 'sub', 'type' => 'text', 'parent' => 'field_story'],
            'field_orphan' => ['name' => 'orphan', 'type' => 'text'],
        ];
        $GLOBALS['wp_stub_post_meta'][1] = [
            'story' => 'Once upon a time.',
            '_story' => 'field_story',
            'sub' => 'A sub field.',
            '_sub' => 'field_sub',
            'orphan' => 'A field without a group.',
            '_orphan' => 'field_orphan',
            'old' => 'A field that no longer exists.',
            '_old' => 'field_old',
        ];

        expect((new ReferencedFields())->of(1, []))->toBe([$story]);
        expect((new ReferencedFields())->of(1, ['story']))->toBe([]);
    });
});
