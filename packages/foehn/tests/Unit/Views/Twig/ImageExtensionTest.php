<?php

declare(strict_types=1);

use Studiometa\Foehn\Attributes\AsTwigExtension;
use Studiometa\Foehn\Data\ImageData;
use Studiometa\Foehn\Images\GlideConfig;
use Studiometa\Foehn\Images\GlideTransformer;
use Studiometa\Foehn\Images\NullTransformer;
use Studiometa\Foehn\Views\Twig\ImageExtension;
use Timber\Image;

/**
 * A Timber image without WordPress: the constructor of Timber is protected, and
 * src() reads the attachment.
 */
function imageExtensionImage(string $src, string $mimeType, ?int $width = null, ?int $height = null): Image
{
    $image = new class extends Image {
        public string $url = '';

        public ?int $w = null;

        public ?int $h = null;

        public function __construct() {}

        public function src($size = 'full'): string
        {
            return $this->url;
        }

        public function width()
        {
            return $this->w;
        }

        public function height()
        {
            return $this->h;
        }
    };
    $image->url = $src;
    $image->post_mime_type = $mimeType;
    $image->w = $width;
    $image->h = $height;

    return $image;
}

describe('ImageExtension', function () {
    $uploads = 'http://example.com/wp-content/uploads/2016/06/';
    $extension = new ImageExtension(new GlideTransformer(new GlideConfig()));

    it('is discovered, so templates can use its function', function () {
        expect(new ReflectionClass(ImageExtension::class)->getAttributes(AsTwigExtension::class))->toHaveCount(1);
    });

    it('transforms a JPEG, PNG or WebP URL', function () use ($uploads, $extension) {
        foreach (['photo.jpg', 'photo.png', 'photo.webp'] as $name) {
            expect($extension->url($uploads . $name, ['w' => 400]))
                ->toContain('http://example.com/_image/2016/06/' . $name);
        }
    });

    it('returns the original URL of an SVG or a GIF', function () use ($uploads, $extension) {
        expect($extension->url($uploads . 'logo.svg', ['w' => 400]))->toBe($uploads . 'logo.svg');
        expect($extension->url($uploads . 'loop.gif', ['w' => 400]))->toBe($uploads . 'loop.gif');
    });

    it('returns the original URL of a file with no known extension', function () use ($uploads, $extension) {
        expect($extension->url($uploads . 'photo', ['w' => 400]))->toBe($uploads . 'photo');
    });

    it('reads the extension without the query string', function () use ($uploads, $extension) {
        expect($extension->url($uploads . 'photo.jpg?v=2', ['w' => 400]))->toContain('/_image/');
    });

    // The attachment knows its type, even when the URL does not show it.
    it('uses the media type of a Timber image', function () use ($uploads, $extension) {
        expect($extension->url(imageExtensionImage($uploads . 'logo.svg', 'image/svg+xml'), [
            'w' => 400,
        ]))->toBe($uploads . 'logo.svg');
        expect($extension->url(imageExtensionImage($uploads . 'photo', 'image/jpeg'), [
            'w' => 400,
        ]))->toContain('http://example.com/_image/2016/06/photo');
    });

    it('returns an empty string for no image', function () use ($extension) {
        expect($extension->url(null, ['w' => 400]))->toBe('');
    });
});

describe('image_sources()', function () {
    $uploads = 'http://example.com/wp-content/uploads/2016/06/';
    $extension = new ImageExtension(new GlideTransformer(new GlideConfig()));

    beforeEach(function () {
        $GLOBALS['wp_stub_attachments'] = [];
    });

    it('gives one candidate per width, and the largest as src', function () use ($uploads, $extension) {
        $sources = $extension->sources(imageExtensionImage($uploads . 'photo.jpg', 'image/jpeg', 3000, 2000), [
            'widths' => [800, 400],
            'sizes' => '50vw',
            'fm' => 'webp',
        ]);

        expect($sources['srcset'])
            ->toBe(
                'http://example.com/_image/2016/06/photo.jpg?w=400&fit=max&fm=webp 400w, http://example.com/_image/2016/06/photo.jpg?w=800&fit=max&fm=webp 800w',
            );
        expect($sources['src'])->toBe('http://example.com/_image/2016/06/photo.jpg?w=800&fit=max&fm=webp');
        expect($sources['sizes'])->toBe('50vw');
    });

    it('uses the default widths and sizes', function () use ($uploads, $extension) {
        $sources = $extension->sources($uploads . 'photo.jpg');

        expect($sources['srcset'])->toContain(' 400w')->toContain(' 2400w');
        expect($sources['sizes'])->toBe('100vw');
    });

    // GlideConfig rounds 801 up to 900: the descriptor is the width of that file.
    it('advertises the width on the grid, not the width asked for', function () use ($uploads, $extension) {
        $sources = $extension->sources(['url' => $uploads . 'photo.jpg', 'width' => 3000, 'height' => 2000], [
            'widths' => [801, 850, 400],
        ]);

        expect($sources['srcset'])
            ->toBe(
                'http://example.com/_image/2016/06/photo.jpg?w=400&fit=max 400w, http://example.com/_image/2016/06/photo.jpg?w=900&fit=max 900w',
            );
    });

    it('drops a width larger than the largest size of the grid', function () use ($uploads, $extension) {
        $sources = $extension->sources($uploads . 'photo.jpg', ['widths' => [800, 9000]]);

        expect($sources['srcset'])->toBe('http://example.com/_image/2016/06/photo.jpg?w=800&fit=max 800w');
    });

    // fit=max does not enlarge the original: a larger width is a file of the
    // original width, advertised once at that width.
    it('advertises the width of the original for a larger width', function () use ($uploads, $extension) {
        $sources = $extension->sources(['url' => $uploads . 'photo.jpg', 'width' => 900, 'height' => 600]);

        expect($sources['srcset'])
            ->toBe(
                'http://example.com/_image/2016/06/photo.jpg?w=400&fit=max 400w, http://example.com/_image/2016/06/photo.jpg?w=800&fit=max 800w, http://example.com/_image/2016/06/photo.jpg?w=1200&fit=max 900w',
            );
        expect($sources['src'])->toBe('http://example.com/_image/2016/06/photo.jpg?w=1200&fit=max');
    });

    it('keeps the width of an original smaller than every width', function () use ($uploads, $extension) {
        $sources = $extension->sources(['url' => $uploads . 'logo.png', 'width' => 320, 'height' => 100]);

        expect($sources['srcset'])->toBe('http://example.com/_image/2016/06/logo.png?w=400&fit=max 320w');
    });

    it('crops each candidate to the ratio, at every width', function () use ($uploads, $extension) {
        $sources = $extension->sources(['url' => $uploads . 'photo.jpg', 'width' => 900, 'height' => 600], [
            'widths' => [800, 1200],
            'crop' => 0.75,
        ]);

        expect($sources['srcset'])
            ->toBe(
                'http://example.com/_image/2016/06/photo.jpg?w=800&h=600&fit=crop 800w, http://example.com/_image/2016/06/photo.jpg?w=1200&h=900&fit=crop 1200w',
            );
    });

    // A 3:2 image in a 1:1 cover box is shown 1.5 times wider than the box.
    it('grows sizes for an image wider than its cover box', function () use ($uploads, $extension) {
        $sources = $extension->sources(['url' => $uploads . 'photo.jpg', 'width' => 3000, 'height' => 2000], [
            'sizes' => '(min-width: 1024px) 50vw, 100vw',
            'cover' => 1,
        ]);

        expect($sources['sizes'])->toBe('(min-width: 1024px) calc(50vw * 1.5), calc(100vw * 1.5)');
    });

    it('keeps sizes for an image narrower than its cover box', function () use ($uploads, $extension) {
        $sources = $extension->sources(['url' => $uploads . 'photo.jpg', 'width' => 2000, 'height' => 3000], [
            'sizes' => '100vw',
            'cover' => 1,
        ]);

        expect($sources['sizes'])->toBe('100vw');
    });

    // fit=crop enlarges the original (Intervention cover()), so a cropped file has
    // the width on the grid, even past the original.
    it('advertises the width on the grid of a crop, past the original', function () use ($uploads, $extension) {
        $sources = $extension->sources(['url' => $uploads . 'photo.jpg', 'width' => 900, 'height' => 600], [
            'widths' => [801, 1600],
            'crop' => 0.5,
        ]);

        expect($sources['srcset'])
            ->toBe(
                'http://example.com/_image/2016/06/photo.jpg?w=900&h=500&fit=crop 900w, http://example.com/_image/2016/06/photo.jpg?w=1600&h=800&fit=crop 1600w',
            );
    });

    it('uses the ratio of the crop for a cover box', function () use ($uploads, $extension) {
        $sources = $extension->sources($uploads . 'photo.jpg', ['crop' => 0.5, 'cover' => 1, 'widths' => [800]]);

        expect($sources['sizes'])->toBe('calc(100vw * 2)');
    });

    it('gives the original URL and no srcset for an SVG or a GIF', function () use ($uploads, $extension) {
        expect($extension->sources($uploads . 'logo.svg'))->toBe([
            'src' => $uploads . 'logo.svg',
            'srcset' => false,
            'sizes' => false,
        ]);
        expect(
            $extension->sources(['url' => $uploads . 'loop.gif', 'mime_type' => 'image/gif'])['srcset'],
        )->toBeFalse();
    });

    it('reads the media type of an ImageData attachment', function () use ($uploads, $extension) {
        $GLOBALS['wp_stub_attachments'][7] = ['mime' => 'image/gif'];

        expect($extension->sources(new ImageData(7, $uploads . 'loop'))['srcset'])->toBeFalse();
        expect($extension->sources(['id' => 7, 'src' => $uploads . 'loop'])['srcset'])->toBeFalse();
    });

    it('gives no srcset with no transformer', function () use ($uploads) {
        $sources = new ImageExtension(new NullTransformer())->sources($uploads . 'photo.jpg');

        expect($sources['srcset'])->toBeFalse();
        expect($sources['src'])->toBe($uploads . 'photo.jpg');
    });
});

describe('figure_glide_attr()', function () {
    $uploads = 'http://example.com/wp-content/uploads/2016/06/';

    it('mounts FigureGlide with the grid of GlideConfig', function () use ($uploads) {
        $extension = new ImageExtension(new GlideTransformer(new GlideConfig(step: 50, maxSize: 2000)));

        expect($extension->figureGlideAttributes($uploads . 'photo.jpg', ['fit' => 'crop']))->toBe([
            'data_component' => 'FigureGlide',
            'data_option_step' => 50,
            'data_option_max_size' => 2000,
            'data_option_fit' => 'crop',
        ]);
    });

    it('does not mount FigureGlide for a type Glide does not support', function () use ($uploads) {
        $extension = new ImageExtension(new GlideTransformer(new GlideConfig()));

        expect($extension->figureGlideAttributes($uploads . 'logo.svg'))->toBe([]);
    });

    it('does not mount FigureGlide with another transformer', function () use ($uploads) {
        expect(new ImageExtension(new NullTransformer())->figureGlideAttributes($uploads . 'photo.jpg'))->toBe([]);
    });

    it('renders a Figure attribute in Twig', function () use ($uploads) {
        $twig = new Twig\Environment(new Twig\Loader\ArrayLoader([
            'figure' => '{{ figure_glide_attr(src, { fm: "webp" })|json_encode|raw }}',
        ]));
        $twig->addExtension(new ImageExtension(new GlideTransformer(new GlideConfig())));

        expect(json_decode($twig->render('figure', ['src' => $uploads . 'photo.jpg']), true))->toBe([
            'data_component' => 'FigureGlide',
            'data_option_step' => 100,
            'data_option_max_size' => 2600,
            'data_option_fm' => 'webp',
        ]);
    });
});
