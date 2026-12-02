<?php

declare(strict_types=1);

use Demo\Hooks\PlaceholderColorHooks;
use Studiometa\Foehn\Attributes\AsAction;
use Studiometa\Foehn\Contracts\ImageTransformer;
use Studiometa\Foehn\Images\NullTransformer;

/** A transformer that reads JPEG only, as the hook asks it. */
function placeholderColorHooks(): PlaceholderColorHooks
{
    return new PlaceholderColorHooks(new class implements ImageTransformer {
        public function supports(string $mimeType): bool
        {
            return $mimeType === 'image/jpeg';
        }

        public function url(string $src, array $transform): string
        {
            return $src;
        }

        public function forget(string $src): void {}
    });
}

describe('PlaceholderColorHooks', function () {
    beforeEach(fn() => wp_stub_reset());

    it('runs when an attachment is added', function () {
        $attrs = new ReflectionMethod(PlaceholderColorHooks::class, 'measure')->getAttributes(AsAction::class);

        expect($attrs[0]->newInstance()->hook)->toBe('add_attachment');
    });

    // The unit suite boots no kernel, so dispatch() throws "Kernel not booted". That
    // exception is how these two tests see whether measure() reaches dispatch().
    it('dispatches the job for an image the transformer can read', function () {
        $GLOBALS['wp_stub_attachments'][12] = ['url' => 'https://foehn.test/a.jpg', 'mime' => 'image/jpeg'];

        expect(fn() => placeholderColorHooks()->measure(12))->toThrow(RuntimeException::class, 'Kernel not booted');
    });

    it('dispatches nothing for a type the transformer cannot read', function () {
        $GLOBALS['wp_stub_attachments'][12] = ['url' => 'https://foehn.test/a.pdf', 'mime' => 'application/pdf'];

        expect(fn() => placeholderColorHooks()->measure(12))->not->toThrow(RuntimeException::class);
        expect(fn() => new PlaceholderColorHooks(new NullTransformer())->measure(12))
            ->not
            ->toThrow(RuntimeException::class);
    });
});
