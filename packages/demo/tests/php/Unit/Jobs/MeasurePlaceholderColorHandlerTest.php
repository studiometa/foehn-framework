<?php

declare(strict_types=1);

use Demo\Jobs\CopyNotLoaded;
use Demo\Jobs\MeasurePlaceholderColor;
use Demo\Jobs\MeasurePlaceholderColorHandler;
use Demo\Models\Photograph;
use Studiometa\Foehn\Attributes\AsJob;
use Studiometa\Foehn\Contracts\ImageTransformer;
use Studiometa\Foehn\Contracts\ProvidesContext;

/** A transformer that adds the transform to the URL, so the test knows the URL it asks for. */
function placeholderColorTransformer(): ImageTransformer
{
    return new class implements ImageTransformer {
        public function supports(string $mimeType): bool
        {
            return $mimeType === 'image/jpeg';
        }

        public function url(string $src, array $transform): string
        {
            return $src . '?' . http_build_query($transform);
        }

        public function forget(string $src): void {}
    };
}

/** A PNG of one colour, as the body of a response. */
function placeholderColorPng(int $red, int $green, int $blue): string
{
    $image = imagecreatetruecolor(100, 60);
    imagefill($image, 0, 0, imagecolorallocate($image, $red, $green, $blue));
    ob_start();
    imagepng($image);

    return (string) ob_get_clean();
}

describe('MeasurePlaceholderColorHandler', function () {
    beforeEach(function () {
        wp_stub_reset();
        $GLOBALS['wp_stub_attachments'][7] = ['url' => 'https://foehn.test/a.jpg', 'mime' => 'image/jpeg'];
        $GLOBALS['wp_stub_remote_headers'] = ['Content-Type' => 'image/png'];
    });

    afterEach(function () {
        $GLOBALS['wp_stub_remote_bodies'] = null;
        $GLOBALS['wp_stub_remote_headers'] = [];
    });

    it('handles MeasurePlaceholderColor as a job of the demo group', function () {
        $attrs = new ReflectionClass(MeasurePlaceholderColorHandler::class)->getAttributes(AsJob::class);
        $parameter = new ReflectionMethod(MeasurePlaceholderColorHandler::class, '__invoke')->getParameters()[0];

        expect($attrs[0]->newInstance()->group)->toBe('demo');
        expect((string) $parameter->getType())->toBe(MeasurePlaceholderColor::class);
    });

    it('gives the average colour of an image', function () {
        $image = imagecreatetruecolor(2, 1);
        imagesetpixel($image, 0, 0, imagecolorallocate($image, 200, 0, 0));
        imagesetpixel($image, 1, 0, imagecolorallocate($image, 0, 0, 100));

        expect(MeasurePlaceholderColorHandler::averageColor($image))->toMatch('/^#[0-9a-f]{6}$/');
        expect(MeasurePlaceholderColorHandler::averageColor(imagecreatefromstring(placeholderColorPng(0, 0, 255))))
            ->toBe('#0000ff');
    });

    // The small copy and not the original, which can be megabytes in the bucket.
    it('stores the colour of the 100 px copy as post meta', function () {
        $GLOBALS['wp_stub_remote_bodies'] = [
            'https://foehn.test/a.jpg?w=100&fit=max' => placeholderColorPng(40, 80, 120),
        ];

        new MeasurePlaceholderColorHandler(placeholderColorTransformer())(new MeasurePlaceholderColor(7));

        expect(get_post_meta(7, Photograph::PLACEHOLDER_COLOR, true))->toBe('#285078');
    });

    it('stores nothing when the copy is not an image', function () {
        $GLOBALS['wp_stub_remote_bodies'] = ['https://foehn.test/a.jpg?w=100&fit=max' => 'Not found'];
        $GLOBALS['wp_stub_remote_headers'] = ['Content-Type' => 'text/html'];

        new MeasurePlaceholderColorHandler(placeholderColorTransformer())(new MeasurePlaceholderColor(7));

        expect(get_post_meta(7, Photograph::PLACEHOLDER_COLOR, true))->toBe('');
    });

    it('stores nothing and does not fail when the request fails', function () {
        $GLOBALS['wp_stub_remote_error'] = true;

        try {
            new MeasurePlaceholderColorHandler(placeholderColorTransformer())(new MeasurePlaceholderColor(7));
        } finally {
            $GLOBALS['wp_stub_remote_error'] = false;
        }

        expect(get_post_meta(7, Photograph::PLACEHOLDER_COLOR, true))->toBe('');
    });
});

describe('CopyNotLoaded', function () {
    it('gives the URL and the status to the reporters', function () {
        $exception = new CopyNotLoaded('https://foehn.test/a.jpg?w=100', 404, 'HTTP 404, text/html');

        expect($exception)->toBeInstanceOf(ProvidesContext::class);
        expect($exception->context())->toBe(['url' => 'https://foehn.test/a.jpg?w=100', 'status' => 404]);
        expect($exception->getMessage())
            ->toBe('The copy https://foehn.test/a.jpg?w=100 did not load: HTTP 404, text/html');
    });
});
