<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Tests\Support;

use Studiometa\Foehn\Attributes\AsBlock;
use Studiometa\Foehn\Contracts\BlockInterface;
use WP_Block;

/**
 * A Føhn block for the tests: a heading is text, a body is rich text, a link is not translatable.
 */
#[AsBlock(name: 'test/hero', title: 'Hero', category: 'design')]
final class HeroBlock implements BlockInterface
{
    public static function attributes(): array
    {
        return [
            'heading' => ['type' => 'string', 'control' => 'text'],
            'body' => ['type' => 'string', 'control' => 'richtext'],
            'link' => ['type' => 'string', 'control' => 'text', 'translatable' => false],
        ];
    }

    public function compose(array $attributes, string $content, WP_Block $block): array
    {
        return $attributes;
    }

    public function render(array $attributes, string $content, WP_Block $block): string
    {
        return '';
    }
}
