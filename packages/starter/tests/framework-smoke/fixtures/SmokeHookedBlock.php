<?php

declare(strict_types=1);

namespace App\Blocks;

use Studiometa\Foehn\Attributes\AsBlock;
use Studiometa\Foehn\Contracts\BlockInterface;
use WP_Block;

/**
 * A block with a block hook, copied into the starter by `BlockHooksTest`.
 */
#[AsBlock(name: 'smoke/hooked', title: 'Smoke hooked', blockHooks: ['core/separator' => 'after'])]
final class SmokeHookedBlock implements BlockInterface
{
    public static function attributes(): array
    {
        return [];
    }

    public function compose(array $attributes, string $content, WP_Block $block): array
    {
        return [];
    }

    public function render(array $attributes, string $content, WP_Block $block): string
    {
        return '<p class="smoke-hooked-block">Hooked</p>';
    }
}
