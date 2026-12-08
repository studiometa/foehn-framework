<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\ImageConfig;
use Studiometa\Foehn\Images\GlideTransformer;

describe('ImageConfig', function () {
    it('has no transformer by default', function () {
        expect(new ImageConfig()->transformer)->toBeNull();
    });

    it('keeps the transformer of the project', function () {
        expect(new ImageConfig(transformer: GlideTransformer::class)->transformer)->toBe(GlideTransformer::class);
    });
});
