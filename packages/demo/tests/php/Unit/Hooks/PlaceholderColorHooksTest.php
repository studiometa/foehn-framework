<?php

declare(strict_types=1);

use Demo\Hooks\PlaceholderColorHooks;
use Studiometa\Foehn\Attributes\AsAction;
use Studiometa\Foehn\Images\NullTransformer;

describe('PlaceholderColorHooks', function () {
    beforeEach(fn() => wp_stub_reset());

    it('runs when an attachment is added', function () {
        $attrs = new ReflectionMethod(PlaceholderColorHooks::class, 'measure')->getAttributes(AsAction::class);

        expect($attrs[0]->newInstance()->hook)->toBe('add_attachment');
    });

    it('queues nothing for a type the transformer cannot read', function () {
        $GLOBALS['wp_stub_attachments'][12] = ['url' => 'https://foehn.test/a.pdf', 'mime' => 'application/pdf'];

        // dispatch() would need the kernel, so returning before it is the assertion.
        new PlaceholderColorHooks(new NullTransformer())->measure(12);

        expect(true)->toBeTrue();
    });
});
