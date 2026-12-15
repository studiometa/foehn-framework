<?php

declare(strict_types=1);

use Studiometa\Foehn\Acf\Layouts\AcfLayoutRegistry;
use Studiometa\Foehn\Attributes\AsAcfBlock;
use Studiometa\Foehn\Attributes\AsAcfLayout;
use Tests\Fixtures\AcfBlockFixture;
use Tests\Fixtures\AcfLayoutFixture;
use Tests\Fixtures\NestingAcfLayoutFixture;

describe('AcfLayoutRegistry', function () {
    it('gives the class of a layout name', function () {
        $registry = new AcfLayoutRegistry();
        $attribute = new AsAcfLayout(name: 'quote', title: 'Quote');
        $registry->register($attribute, AcfLayoutFixture::class);

        expect($registry->get('quote'))->toBe(['attribute' => $attribute, 'className' => AcfLayoutFixture::class]);
        expect($registry->get('missing'))->toBeNull();
        expect(array_keys($registry->all()))->toBe(['quote']);
    });

    it('registers a block under its name without the acf/ prefix', function () {
        $registry = new AcfLayoutRegistry();
        $registry->register(new AsAcfBlock(name: 'testimonial', title: 'Testimonial'), AcfBlockFixture::class);

        expect($registry->get('testimonial')['className'] ?? null)->toBe(AcfBlockFixture::class);
        expect($registry->get('acf/testimonial'))->toBeNull();
    });

    it('gives a name to an #[AsAcfLayout] over a block, in either order', function () {
        $block = new AsAcfBlock(name: 'quote', title: 'Quote block');
        $layout = new AsAcfLayout(name: 'quote', title: 'Quote');

        $blockFirst = new AcfLayoutRegistry();
        $blockFirst->register($block, AcfBlockFixture::class);
        $blockFirst->register($layout, AcfLayoutFixture::class);

        $layoutFirst = new AcfLayoutRegistry();
        $layoutFirst->register($layout, AcfLayoutFixture::class);
        $layoutFirst->register($block, AcfBlockFixture::class);

        expect($blockFirst->get('quote')['className'] ?? null)->toBe(AcfLayoutFixture::class);
        expect($layoutFirst->get('quote')['className'] ?? null)->toBe(AcfLayoutFixture::class);
    });

    it('keeps the first of two classes of the same kind', function () {
        $registry = new AcfLayoutRegistry();
        $registry->register(new AsAcfLayout(name: 'quote', title: 'Quote'), AcfLayoutFixture::class);
        $registry->register(new AsAcfLayout(name: 'quote', title: 'Other'), NestingAcfLayoutFixture::class);

        expect($registry->get('quote')['className'] ?? null)->toBe(AcfLayoutFixture::class);
    });
});
