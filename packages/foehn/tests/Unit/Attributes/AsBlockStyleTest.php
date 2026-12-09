<?php

declare(strict_types=1);

use Studiometa\Foehn\Attributes\AsBlockStyle;

describe('AsBlockStyle', function () {
    it('can be instantiated with minimal parameters', function () {
        $attribute = new AsBlockStyle(block: 'core/image', name: 'polaroid', label: 'Polaroid');

        expect($attribute->block)->toBe('core/image');
        expect($attribute->name)->toBe('polaroid');
        expect($attribute->label)->toBe('Polaroid');
        expect($attribute->isDefault)->toBeFalse();
        expect($attribute->inlineStyle)->toBeNull();
        expect($attribute->styleHandle)->toBeNull();
        expect($attribute->styleData)->toBe([]);
    });

    it('can be instantiated with all parameters', function () {
        $attribute = new AsBlockStyle(
            block: ['core/quote', 'core/pullquote'],
            name: 'serif',
            label: 'Serif',
            isDefault: true,
            inlineStyle: '.is-style-serif { font-family: serif; }',
            styleHandle: 'acme-serif',
            styleData: ['typography' => ['fontFamily' => 'serif']],
        );

        expect($attribute->block)->toBe(['core/quote', 'core/pullquote']);
        expect($attribute->isDefault)->toBeTrue();
        expect($attribute->inlineStyle)->toBe('.is-style-serif { font-family: serif; }');
        expect($attribute->styleHandle)->toBe('acme-serif');
        expect($attribute->styleData)->toBe(['typography' => ['fontFamily' => 'serif']]);
    });

    it('lists the block names, from one name or from several', function () {
        expect(new AsBlockStyle(block: 'core/image', name: 'a', label: 'A')->blocks())->toBe(['core/image']);
        expect(new AsBlockStyle(block: ['core/quote', 'core/pullquote'], name: 'b', label: 'B')->blocks())->toBe([
            'core/quote',
            'core/pullquote',
        ]);
    });

    it('is a repeatable class attribute', function () {
        $flags = new ReflectionClass(AsBlockStyle::class)->getAttributes(Attribute::class)[0]->newInstance()->flags;

        expect($flags & Attribute::TARGET_CLASS)->toBeTruthy();
        expect($flags & Attribute::IS_REPEATABLE)->toBeTruthy();
    });

    it('is readonly', function () {
        expect(AsBlockStyle::class)->toBeReadonlyClass();
    });
});
