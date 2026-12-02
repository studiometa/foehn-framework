<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Site;

/**
 * `ContentImageHooks` and the media type of an attachment, in a real WordPress.
 *
 * The unit suite gives the hook a media type through a stub. Only a real site shows
 * that `wp_content_img_tag` gives the attachment ID, and that the media type of that
 * attachment keeps an SVG and a GIF out of the transformer.
 */

/**
 * @return array<string, string>|null
 */
function contentImageTypes(): ?array
{
    $output = Site::wp('wp eval-file tests/framework-smoke/fixtures/content-image-types.php');

    return $output === null ? null : json_decode($output, true);
}

beforeEach(function () {
    Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.');
});

it('gives a JPEG in content a srcset of transformer URLs', function () {
    expect(contentImageTypes()['photo.jpg'] ?? null)->toMatch('/srcset="[^"]*\/_image\/foehn-smoke\/photo\.jpg/');
});

// fit=max, so Glide never makes a file larger than the original.
it('asks Glide for fit=max in the srcset of content images', function () {
    expect(contentImageTypes()['photo.jpg'] ?? null)->toMatch('/photo\.jpg\?w=400&(amp;)?fit=max 400w/');
});

it('keeps the original src of a GIF and an SVG in content, with no srcset', function () {
    $tags = contentImageTypes();

    expect($tags)->toBeArray();

    foreach (['loop.gif', 'logo.svg'] as $name) {
        expect($tags[$name])->toContain('/foehn-smoke/' . $name . '"');
        expect($tags[$name])->not->toContain('/_image/');
        expect($tags[$name])->not->toContain('srcset=');
    }
});
