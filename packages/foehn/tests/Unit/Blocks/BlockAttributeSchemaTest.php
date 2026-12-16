<?php

declare(strict_types=1);

use Studiometa\Foehn\Blocks\BlockAttributeSchema;

describe('BlockAttributeSchema::toRegistration', function () {
    it('strips the editor only keys', function () {
        $registration = BlockAttributeSchema::toRegistration([
            'title' => [
                'type' => 'string',
                'default' => 'Hello',
                'control' => 'textarea',
                'label' => 'The title',
                'help' => 'Shown as a heading',
                'options' => ['a' => 'A'],
            ],
        ]);

        expect($registration['title'])->toBe([
            'type' => 'string',
            'default' => 'Hello',
        ]);
    });

    it('passes every other key through untouched', function () {
        $registration = BlockAttributeSchema::toRegistration([
            'align' => [
                'type' => 'string',
                'enum' => ['left', 'right'],
                'source' => 'attribute',
                'selector' => 'img',
                'default' => 'left',
            ],
        ]);

        expect($registration['align'])->toBe([
            'type' => 'string',
            'enum' => ['left', 'right'],
            'source' => 'attribute',
            'selector' => 'img',
            'default' => 'left',
        ]);
    });

    it('keeps the attribute order and handles an empty schema', function () {
        expect(BlockAttributeSchema::toRegistration([]))->toBe([]);

        $registration = BlockAttributeSchema::toRegistration([
            'b' => ['type' => 'string'],
            'a' => ['type' => 'number'],
        ]);

        expect(array_keys($registration))->toBe(['b', 'a']);
    });
});

describe('BlockAttributeSchema::toEditorFields', function () {
    it('derives the control from the attribute type', function () {
        $fields = BlockAttributeSchema::toEditorFields([
            'text' => ['type' => 'string'],
            'flag' => ['type' => 'boolean'],
            'ratio' => ['type' => 'number'],
            'count' => ['type' => 'integer'],
        ]);

        expect($fields['text']['control'])->toBe('text');
        expect($fields['flag']['control'])->toBe('toggle');
        expect($fields['ratio']['control'])->toBe('number');
        expect($fields['count']['control'])->toBe('number');
    });

    it('resolves no control for unsupported types', function () {
        $fields = BlockAttributeSchema::toEditorFields([
            'items' => ['type' => 'array'],
            'meta' => ['type' => 'object'],
            'nothing' => ['type' => null],
            'untyped' => ['default' => 1],
        ]);

        expect($fields['items']['control'])->toBeNull();
        expect($fields['meta']['control'])->toBeNull();
        expect($fields['nothing']['control'])->toBeNull();
        expect($fields['untyped']['control'])->toBeNull();
    });

    it('honours an explicit supported control', function () {
        $fields = BlockAttributeSchema::toEditorFields([
            'body' => ['type' => 'string', 'control' => 'textarea'],
            'imageId' => ['type' => 'number', 'control' => 'image'],
        ]);

        expect($fields['body']['control'])->toBe('textarea');
        expect($fields['imageId']['control'])->toBe('image');
    });

    it('falls back to the type derived control for an unsupported explicit control', function () {
        $fields = BlockAttributeSchema::toEditorFields([
            'color' => ['type' => 'string', 'control' => 'color-picker'],
            'ratio' => ['type' => 'number', 'control' => 'range'],
            'meta' => ['type' => 'object', 'control' => 'repeater'],
        ]);

        // A dropped field would be invisible in the sidebar with nothing to grep for.
        expect($fields['color']['control'])->toBe('text');
        expect($fields['ratio']['control'])->toBe('number');
        expect($fields['meta']['control'])->toBeNull();
    });

    it('keeps the schema type in the field descriptor', function () {
        $fields = BlockAttributeSchema::toEditorFields([
            'ratio' => ['type' => 'number'],
            'count' => ['type' => 'integer'],
            'title' => ['type' => 'string'],
            'untyped' => ['default' => 1],
        ]);

        // `number` and `integer` share one control, so only the type tells the editor
        // to round: a float on an integer attribute is rejected by WordPress.
        expect($fields['ratio']['type'])->toBe('number');
        expect($fields['count']['type'])->toBe('integer');
        expect($fields['count']['control'])->toBe('number');
        expect($fields['title']['type'])->toBe('string');
        expect($fields['untyped']['type'])->toBeNull();
    });

    it('reads a list of options as raw values, not as array indices', function () {
        $fields = BlockAttributeSchema::toEditorFields([
            'size' => [
                'type' => 'string',
                'default' => 'small',
                'control' => 'select',
                'options' => ['small', 'large'],
            ],
        ]);

        // Taking the array key here would store 0 or 1 in a string attribute, which
        // WordPress drops on render in favour of the default.
        expect($fields['size']['options'])->toBe([
            ['label' => 'small', 'value' => 'small'],
            ['label' => 'large', 'value' => 'large'],
        ]);
    });

    it('coerces option values to the declared attribute type', function () {
        $fields = BlockAttributeSchema::toEditorFields([
            'level' => ['type' => 'integer', 'control' => 'select', 'options' => ['2' => 'H2', '3' => 'H3']],
            'label' => ['type' => 'string', 'control' => 'select', 'options' => [2 => 'Two', 3 => 'Three']],
        ]);

        expect($fields['level']['options'])->toBe([
            ['label' => 'H2', 'value' => 2],
            ['label' => 'H3', 'value' => 3],
        ]);
        expect($fields['label']['options'])->toBe([
            ['label' => 'Two', 'value' => '2'],
            ['label' => 'Three', 'value' => '3'],
        ]);
    });

    it('coerces enum values to the declared attribute type', function () {
        $fields = BlockAttributeSchema::toEditorFields([
            'columns' => ['type' => 'integer', 'control' => 'select', 'enum' => ['2', 3]],
        ]);

        expect($fields['columns']['options'])->toBe([
            ['label' => '2', 'value' => 2],
            ['label' => '3', 'value' => 3],
        ]);
    });

    it('resolves a string attribute with options to a select', function () {
        $fields = BlockAttributeSchema::toEditorFields([
            'variant' => [
                'type' => 'string',
                'options' => ['light' => 'Light', 'dark' => 'Dark'],
            ],
        ]);

        expect($fields['variant']['control'])->toBe('select');
        expect($fields['variant']['options'])->toBe([
            ['label' => 'Light', 'value' => 'light'],
            ['label' => 'Dark', 'value' => 'dark'],
        ]);
    });

    it('resolves a string attribute with an enum to a select', function () {
        $fields = BlockAttributeSchema::toEditorFields([
            'align' => ['type' => 'string', 'enum' => ['left', 'right']],
        ]);

        expect($fields['align']['control'])->toBe('select');
        expect($fields['align']['options'])->toBe([
            ['label' => 'left', 'value' => 'left'],
            ['label' => 'right', 'value' => 'right'],
        ]);
    });

    it('keeps an already normalized options list', function () {
        $fields = BlockAttributeSchema::toEditorFields([
            'size' => [
                'type' => 'string',
                'options' => [
                    ['label' => 'Small', 'value' => 'sm'],
                    ['label' => 'Large', 'value' => 'lg'],
                ],
            ],
        ]);

        expect($fields['size']['options'])->toBe([
            ['label' => 'Small', 'value' => 'sm'],
            ['label' => 'Large', 'value' => 'lg'],
        ]);
    });

    it('does not resolve a select for a non string attribute with options', function () {
        $fields = BlockAttributeSchema::toEditorFields([
            'level' => ['type' => 'number', 'options' => [2 => 'H2', 3 => 'H3']],
        ]);

        expect($fields['level']['control'])->toBe('number');
        expect($fields['level']['options'])->toBeNull();
    });

    it('humanizes the attribute key when no label is given', function () {
        $fields = BlockAttributeSchema::toEditorFields([
            'ctaLabel' => ['type' => 'string'],
            'image_id' => ['type' => 'number'],
            'title' => ['type' => 'string'],
            'backgroundImageUrl' => ['type' => 'string'],
        ]);

        expect($fields['ctaLabel']['label'])->toBe('Cta label');
        expect($fields['image_id']['label'])->toBe('Image id');
        expect($fields['title']['label'])->toBe('Title');
        expect($fields['backgroundImageUrl']['label'])->toBe('Background image url');
    });

    it('uses the explicit label and help when given', function () {
        $fields = BlockAttributeSchema::toEditorFields([
            'ctaLabel' => ['type' => 'string', 'label' => 'Button text', 'help' => 'Keep it short'],
        ]);

        expect($fields['ctaLabel']['label'])->toBe('Button text');
        expect($fields['ctaLabel']['help'])->toBe('Keep it short');
    });

    it('falls back to a null help', function () {
        $fields = BlockAttributeSchema::toEditorFields([
            'title' => ['type' => 'string'],
        ]);

        expect($fields['title']['help'])->toBeNull();
    });

    it('returns one entry per attribute in the same order', function () {
        $fields = BlockAttributeSchema::toEditorFields([
            'zeta' => ['type' => 'string'],
            'alpha' => ['type' => 'boolean'],
        ]);

        expect(array_keys($fields))->toBe(['zeta', 'alpha']);
        expect(array_keys($fields['zeta']))->toBe([
            'control',
            'type',
            'label',
            'help',
            'placeholder',
            'options',
            'allowedTypes',
            'postTypes',
        ]);
    });

    it('returns an empty array for an empty schema', function () {
        expect(BlockAttributeSchema::toEditorFields([]))->toBe([]);
    });
});

describe('BlockAttributeSchema media and relation controls', function () {
    it('offers the six heading levels to a headingLevel control', function () {
        $fields = BlockAttributeSchema::toEditorFields([
            'titleLevel' => ['type' => 'integer', 'control' => 'headingLevel', 'default' => 2],
        ]);

        expect($fields['titleLevel']['control'])->toBe('headingLevel');
        expect($fields['titleLevel']['options'])->toHaveCount(6);
        expect($fields['titleLevel']['options'][0])->toBe(['label' => 'H1', 'value' => 1]);
        expect($fields['titleLevel']['options'][5])->toBe(['label' => 'H6', 'value' => 6]);
    });

    it('lets the schema restrict the levels of a headingLevel control', function () {
        $fields = BlockAttributeSchema::toEditorFields([
            'titleLevel' => ['type' => 'integer', 'control' => 'headingLevel', 'enum' => [2, 3]],
        ]);

        expect($fields['titleLevel']['options'])->toBe([
            ['label' => '2', 'value' => 2],
            ['label' => '3', 'value' => 3],
        ]);
    });

    it('honours the gallery, file and posts controls', function () {
        $fields = BlockAttributeSchema::toEditorFields([
            'images' => ['type' => 'array', 'control' => 'gallery'],
            'son' => ['type' => 'integer', 'control' => 'file'],
            'relations' => ['type' => 'array', 'control' => 'posts'],
        ]);

        expect($fields['images']['control'])->toBe('gallery');
        expect($fields['son']['control'])->toBe('file');
        expect($fields['relations']['control'])->toBe('posts');
    });

    it('passes the allowed media types and the searched post types to the editor', function () {
        $fields = BlockAttributeSchema::toEditorFields([
            'son' => ['type' => 'integer', 'control' => 'file', 'allowedTypes' => ['audio']],
            'relations' => [
                'type' => 'array',
                'control' => 'posts',
                'postTypes' => ['termes', 'liens'],
            ],
        ]);

        expect($fields['son']['allowedTypes'])->toBe(['audio']);
        expect($fields['relations']['postTypes'])->toBe(['termes', 'liens']);
    });

    it('leaves both lists null when absent, so the editor applies its own default', function () {
        $fields = BlockAttributeSchema::toEditorFields([
            'images' => ['type' => 'array', 'control' => 'gallery'],
        ]);

        expect($fields['images']['allowedTypes'])->toBeNull();
        expect($fields['images']['postTypes'])->toBeNull();
    });

    it('drops non string entries rather than passing them to the editor', function () {
        $fields = BlockAttributeSchema::toEditorFields([
            'son' => ['type' => 'integer', 'control' => 'file', 'allowedTypes' => ['audio', 42, '']],
            'other' => ['type' => 'integer', 'control' => 'file', 'allowedTypes' => [42]],
        ]);

        expect($fields['son']['allowedTypes'])->toBe(['audio']);
        // Nothing usable left is the same as nothing given.
        expect($fields['other']['allowedTypes'])->toBeNull();
    });

    it('keeps the new editor only keys away from WordPress', function () {
        $registration = BlockAttributeSchema::toRegistration([
            'relations' => [
                'type' => 'array',
                'items' => ['type' => 'integer'],
                'default' => [],
                'control' => 'posts',
                'postTypes' => ['termes'],
                'allowedTypes' => ['audio'],
            ],
        ]);

        expect($registration['relations'])->toBe([
            'type' => 'array',
            'items' => ['type' => 'integer'],
            'default' => [],
        ]);
    });
});

describe('BlockAttributeSchema richtext and placeholder', function () {
    it('accepts the richtext control', function () {
        $fields = BlockAttributeSchema::toEditorFields([
            'caption' => ['type' => 'string', 'control' => 'richtext'],
        ]);

        expect($fields['caption']['control'])->toBe('richtext');
    });

    it('passes the placeholder to the editor and keeps it out of the registration', function () {
        $schema = ['title' => ['type' => 'string', 'placeholder' => 'Type a title']];

        expect(BlockAttributeSchema::toEditorFields($schema)['title']['placeholder'])->toBe('Type a title');
        expect(BlockAttributeSchema::toRegistration($schema)['title'])->toBe(['type' => 'string']);
    });
});

describe('BlockAttributeSchema::translatableAttributes', function () {
    it('lists the text, textarea and richtext attributes with their format', function () {
        expect(BlockAttributeSchema::translatableAttributes([
            'title' => ['type' => 'string'],
            'summary' => ['type' => 'string', 'control' => 'textarea'],
            'caption' => ['type' => 'string', 'control' => 'richtext'],
            'size' => ['type' => 'string', 'enum' => ['s', 'l']],
            'visible' => ['type' => 'boolean'],
            'count' => ['type' => 'integer'],
            'image' => ['type' => 'integer', 'control' => 'image'],
        ]))->toBe(['title' => 'text', 'summary' => 'text', 'caption' => 'html']);
    });

    it('leaves out an attribute that opts out', function () {
        expect(BlockAttributeSchema::translatableAttributes([
            'title' => ['type' => 'string'],
            'slug' => ['type' => 'string', 'translatable' => false],
            'code' => ['type' => 'string', 'control' => 'richtext', 'translatable' => false],
        ]))->toBe(['title' => 'text']);
    });

    it('keeps translatable out of the registration', function () {
        expect(BlockAttributeSchema::toRegistration([
            'slug' => ['type' => 'string', 'translatable' => false],
        ])['slug'])->toBe(['type' => 'string']);
    });
});
