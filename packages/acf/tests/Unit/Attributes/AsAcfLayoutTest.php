<?php

declare(strict_types=1);

use Studiometa\Foehn\Attributes\AsAcfLayout;

describe('AsAcfLayout', function () {
    it('can be instantiated with minimal parameters', function () {
        $attribute = new AsAcfLayout(name: 'quote', title: 'Quote');

        expect($attribute->name)->toBe('quote');
        expect($attribute->title)->toBe('Quote');
        expect($attribute->template)->toBeNull();
    });

    it('renders with flexible/<name> when it names no template', function () {
        expect(new AsAcfLayout(name: 'quote', title: 'Quote')->getTemplate())->toBe('flexible/quote');
    });

    it('renders with the template it names', function () {
        $attribute = new AsAcfLayout(name: 'quote', title: 'Quote', template: 'components/quote');

        expect($attribute->getTemplate())->toBe('components/quote');
    });

    it('is a readonly class that targets classes', function () {
        $reflection = new ReflectionClass(AsAcfLayout::class);
        $attribute = $reflection->getAttributes(Attribute::class)[0]->newInstance();

        expect(AsAcfLayout::class)->toBeReadonlyClass();
        expect($attribute->flags)->toBe(Attribute::TARGET_CLASS);
    });
});
