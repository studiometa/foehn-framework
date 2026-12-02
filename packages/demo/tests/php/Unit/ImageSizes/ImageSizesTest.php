<?php

declare(strict_types=1);

use Demo\ImageSizes\CardImageSize;
use Studiometa\Foehn\Attributes\AsImageSize;

describe('ImageSizes', function () {
    it('CardImageSize has correct dimensions', function () {
        $ref = new ReflectionClass(CardImageSize::class);
        $attrs = $ref->getAttributes(AsImageSize::class);

        expect($attrs)->toHaveCount(1);

        $attr = $attrs[0]->newInstance();

        expect($attr->width)->toBe(800);
        expect($attr->height)->toBe(600);
        expect($attr->crop)->toBeTrue();
    });
});
