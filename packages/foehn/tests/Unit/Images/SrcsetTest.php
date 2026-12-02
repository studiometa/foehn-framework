<?php

declare(strict_types=1);

use Studiometa\Foehn\Images\GlideConfig;
use Studiometa\Foehn\Images\GlideTransformer;
use Studiometa\Foehn\Images\NullTransformer;
use Studiometa\Foehn\Images\Srcset;

describe('Srcset', function () {
    $src = 'http://example.com/wp-content/uploads/2016/06/photo.jpg';
    $glide = new GlideTransformer(new GlideConfig());
    $url = static fn(string $query): string => 'http://example.com/_image/2016/06/photo.jpg?' . $query;

    // GlideConfig rounds 801 up to 900: the descriptor is the width of that file.
    it('advertises the width on the grid, not the width asked for', function () use ($src, $glide, $url) {
        expect(Srcset::candidates($glide, $src, [801, 850, 400], 3000))->toBe([
            400 => $url('w=400&fit=max'),
            900 => $url('w=900&fit=max'),
        ]);
    });

    it('drops a width larger than the largest size of the grid', function () use ($src, $glide, $url) {
        expect(Srcset::candidates($glide, $src, [800, 9000]))->toBe([800 => $url('w=800&fit=max')]);
    });

    it('advertises a larger width once, at the width of the original', function () use ($src, $glide, $url) {
        expect(Srcset::candidates($glide, $src, [400, 800, 1200, 1600], 900))->toBe([
            400 => $url('w=400&fit=max'),
            800 => $url('w=800&fit=max'),
            900 => $url('w=1200&fit=max'),
        ]);
    });

    it('keeps the grid widths when the width of the original is not known', function () use ($src, $glide) {
        expect(array_keys(Srcset::candidates($glide, $src, [400, 2400])))->toBe([400, 2400]);
    });

    // fit=crop enlarges the original, so a cropped file has the width on the grid.
    it('advertises the width on the grid of a crop, past the original', function () use ($src, $glide, $url) {
        expect(Srcset::candidates($glide, $src, [801, 1600], 900, 0.5, 'webp'))->toBe([
            900 => $url('w=900&h=500&fit=crop&fm=webp'),
            1600 => $url('w=1600&h=800&fit=crop&fm=webp'),
        ]);
    });

    it('has no candidate when the transformer hands the URL back', function () use ($src) {
        expect(Srcset::candidates(new NullTransformer(), $src, [400, 800], 3000))->toBe([]);
    });

    it('writes the srcset attribute', function () {
        expect(Srcset::attribute([400 => 'a.jpg', 900 => 'b.jpg']))->toBe('a.jpg 400w, b.jpg 900w');
    });
});
