<?php

declare(strict_types=1);

use Studiometa\Foehn\Attributes\AsBlockVariation;

describe('AsBlockVariation', function () {
    it('can be instantiated with minimal parameters', function () {
        $attribute = new AsBlockVariation(block: 'core/group', name: 'card', title: 'Card');

        expect($attribute->block)->toBe('core/group');
        expect($attribute->name)->toBe('card');
        expect($attribute->title)->toBe('Card');
        expect($attribute->description)->toBeNull();
        expect($attribute->icon)->toBeNull();
        expect($attribute->category)->toBeNull();
        expect($attribute->keywords)->toBe([]);
        expect($attribute->attributes)->toBe([]);
        expect($attribute->innerBlocks)->toBe([]);
        expect($attribute->scope)->toBe([]);
        expect($attribute->isActive)->toBe([]);
        expect($attribute->isDefault)->toBeFalse();
    });

    it('gives only the name and the title when nothing else is set', function () {
        $attribute = new AsBlockVariation(block: 'core/group', name: 'card', title: 'Card');

        expect($attribute->toVariation())->toBe(['name' => 'card', 'title' => 'Card']);
    });

    it('gives each argument that is set, with the keys the editor reads', function () {
        $attribute = new AsBlockVariation(
            block: 'core/group',
            name: 'card',
            title: 'Card',
            description: 'A card.',
            icon: 'id',
            category: 'design',
            keywords: ['card'],
            attributes: ['className' => 'card'],
            innerBlocks: [['core/paragraph']],
            scope: ['inserter'],
            isActive: ['className'],
            isDefault: true,
        );

        expect($attribute->toVariation())->toBe([
            'name' => 'card',
            'title' => 'Card',
            'description' => 'A card.',
            'icon' => 'id',
            'category' => 'design',
            'keywords' => ['card'],
            'attributes' => ['className' => 'card'],
            'innerBlocks' => [['core/paragraph']],
            'scope' => ['inserter'],
            'isActive' => ['className'],
            'isDefault' => true,
        ]);
    });

    it('is a repeatable class attribute', function () {
        $flags = new ReflectionClass(AsBlockVariation::class)->getAttributes(Attribute::class)[0]->newInstance()->flags;

        expect($flags & Attribute::TARGET_CLASS)->toBeTruthy();
        expect($flags & Attribute::IS_REPEATABLE)->toBeTruthy();
    });

    it('is readonly', function () {
        expect(AsBlockVariation::class)->toBeReadonlyClass();
    });
});
