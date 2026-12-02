<?php

declare(strict_types=1);

use Studiometa\Foehn\Attributes\AsTwigExtension;
use Studiometa\Foehn\Images\GlideConfig;
use Studiometa\Foehn\Images\GlideTransformer;
use Studiometa\Foehn\Views\Twig\ImageExtension;
use Timber\Image;

/**
 * A Timber image without WordPress: the constructor of Timber is protected, and
 * src() reads the attachment.
 */
function imageExtensionImage(string $src, string $mimeType): Image
{
    $image = new class extends Image {
        public string $url = '';

        public function __construct() {}

        public function src($size = 'full'): string
        {
            return $this->url;
        }
    };
    $image->url = $src;
    $image->post_mime_type = $mimeType;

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
            expect($extension->url($uploads . $name, ['w' => 400]))->toContain('/_image/2016/06/' . $name);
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
        ]))->toContain('/_image/2016/06/photo');
    });

    it('returns an empty string for no image', function () use ($extension) {
        expect($extension->url(null, ['w' => 400]))->toBe('');
    });
});
