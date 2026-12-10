<?php

declare(strict_types=1);

use Studiometa\Foehn\Hooks\Cleanup\DisableBlockStyles;

beforeEach(fn() => wp_stub_reset());

describe('DisableBlockStyles', function () {
    it('dequeues block library styles', function () {
        $hooks = new DisableBlockStyles();
        $hooks->disableBlockStyles();

        $calls = wp_stub_get_calls('wp_dequeue_style');
        $handles = array_map(fn(array $call) => $call['args']['handle'], $calls);

        expect($handles)->toContain('wp-block-library');
        expect($handles)->toContain('wp-block-library-theme');
        expect($handles)->toContain('classic-theme-styles');
    });

    it('dequeues only the handles it is given', function () {
        new DisableBlockStyles(handles: ['classic-theme-styles'])->disableBlockStyles();

        $handles = array_map(
            static fn(array $call): string => $call['args']['handle'],
            wp_stub_get_calls('wp_dequeue_style'),
        );

        expect($handles)->toBe(['classic-theme-styles']);
    });

    it('refuses a handle that is not a string', function () {
        expect(fn() => new DisableBlockStyles(handles: ['wp-block-library', '']))
            ->toThrow(InvalidArgumentException::class, '`handles[1]` must be a non-empty string, string given');
    });

    it('has AsAction attribute on wp_enqueue_scripts hook', function () {
        $method = new ReflectionMethod(DisableBlockStyles::class, 'disableBlockStyles');
        $attributes = $method->getAttributes(\Studiometa\Foehn\Attributes\AsAction::class);

        expect($attributes)->toHaveCount(1);
        expect($attributes[0]->newInstance()->hook)->toBe('wp_enqueue_scripts');
    });

    it('runs at priority 100 to ensure styles are already enqueued', function () {
        $method = new ReflectionMethod(DisableBlockStyles::class, 'disableBlockStyles');
        $attributes = $method->getAttributes(\Studiometa\Foehn\Attributes\AsAction::class);

        expect($attributes[0]->newInstance()->priority)->toBe(100);
    });
});
