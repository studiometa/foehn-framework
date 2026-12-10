<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use Studiometa\Foehn\Attributes\AsBlock;
use Studiometa\Foehn\Contracts\BlockInterface;
use WP_Block;

#[AsBlock(name: 'test/byline', title: 'Byline', blockHooks: [
    'core/post-title' => 'after',
    'core/group' => 'lastChild',
])]
final class HookedBlockFixture implements BlockInterface
{
    public static function attributes(): array
    {
        return [];
    }

    public function compose(array $attributes, string $content, WP_Block $block): array
    {
        return $attributes;
    }

    public function render(array $attributes, string $content, WP_Block $block): string
    {
        return '<p>Byline</p>';
    }
}
