<?php

declare(strict_types=1);

use Studiometa\Foehn\Attributes\AsAdminFilter;

describe('AsAdminFilter', function () {
    it('needs a key, a label and options', function () {
        $attribute = new AsAdminFilter(key: 'color', label: 'All colors', options: ['red' => 'Red']);

        expect($attribute->options)->toBe(['red' => 'Red']);
        expect($attribute->meta)->toBeNull();
        expect($attribute->query)->toBeNull();
        expect($attribute->postType)->toBeNull();
    });

    it('is repeatable on a class', function () {
        $attribute = new ReflectionClass(AsAdminFilter::class)->getAttributes(Attribute::class)[0]->newInstance();

        expect($attribute->flags)->toBe(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE);
    });
});
