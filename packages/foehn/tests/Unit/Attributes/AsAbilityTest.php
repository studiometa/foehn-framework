<?php

declare(strict_types=1);

use Studiometa\Foehn\Attributes\AsAbility;

describe('AsAbility', function () {
    it('can be instantiated with defaults', function () {
        $ability = new AsAbility(name: 'theme/find-events', label: 'Find events', description: 'Finds events.');

        expect($ability->name)->toBe('theme/find-events');
        expect($ability->label)->toBe('Find events');
        expect($ability->description)->toBe('Finds events.');
        expect($ability->capability)->toBe('edit_posts');
        expect($ability->public)->toBeFalse();
        expect($ability->category)->toBe('site');
        expect($ability->readonly)->toBeNull();
        expect($ability->destructive)->toBeNull();
        expect($ability->idempotent)->toBeNull();
    });

    it('accepts every argument', function () {
        $ability = new AsAbility(
            name: 'shop/update-stock',
            label: 'Update stock',
            description: 'Sets the stock of a product.',
            capability: 'manage_options',
            public: true,
            category: 'user',
            readonly: false,
            destructive: true,
            idempotent: true,
        );

        expect($ability->capability)->toBe('manage_options');
        expect($ability->public)->toBeTrue();
        expect($ability->category)->toBe('user');
        expect($ability->readonly)->toBeFalse();
        expect($ability->destructive)->toBeTrue();
        expect($ability->idempotent)->toBeTrue();
    });

    it('is readonly', function () {
        expect(AsAbility::class)->toBeReadonlyClass();
    });

    it('targets classes only', function () {
        $attribute = new ReflectionClass(AsAbility::class)->getAttributes(Attribute::class)[0]->newInstance();

        expect($attribute->flags)->toBe(Attribute::TARGET_CLASS);
    });
});
