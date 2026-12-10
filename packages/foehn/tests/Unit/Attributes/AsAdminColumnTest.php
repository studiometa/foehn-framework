<?php

declare(strict_types=1);

use Studiometa\Foehn\Attributes\AsAdminColumn;

describe('AsAdminColumn', function () {
    it('needs only a key and a label', function () {
        $attribute = new AsAdminColumn(key: 'price', label: 'Price');

        expect($attribute->meta)->toBeNull();
        expect($attribute->render)->toBeNull();
        expect($attribute->sortable)->toBeFalse();
        expect($attribute->numeric)->toBeFalse();
        expect($attribute->sort)->toBeNull();
        expect($attribute->after)->toBeNull();
        expect($attribute->postType)->toBeNull();
    });

    it('is sortable when it says so, or when it has a sort method', function () {
        expect(new AsAdminColumn('price', 'Price', meta: 'price')->isSortable())->toBeFalse();
        expect(new AsAdminColumn('price', 'Price', meta: 'price', sortable: true)->isSortable())->toBeTrue();
        expect(new AsAdminColumn('price', 'Price', sort: 'sortByPrice')->isSortable())->toBeTrue();
    });

    it('is repeatable on a class', function () {
        $attribute = new ReflectionClass(AsAdminColumn::class)->getAttributes(Attribute::class)[0]->newInstance();

        expect($attribute->flags)->toBe(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE);
    });
});
