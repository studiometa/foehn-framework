<?php

declare(strict_types=1);

namespace App\Blocks;

use Studiometa\Foehn\Attributes\AsBlock;
use Studiometa\Foehn\Contracts\BlockInterface;
use Studiometa\Foehn\Contracts\ViewEngineInterface;
use WP_Block;

#[AsBlock(
    name: 'theme/hero',
    title: 'Hero',
    category: 'theme',
    template: 'blocks/hero',
    allowedBlocks: ['core/paragraph'],
)]
final readonly class HeroBlock implements BlockInterface
{
    public function __construct(
        private ViewEngineInterface $view,
    ) {}

    public static function attributes(): array
    {
        return [];
    }

    public function compose(array $attributes, string $content, WP_Block $block): array
    {
        return ['content' => $content];
    }

    public function render(array $attributes, string $content, WP_Block $block): string
    {
        return $this->view->render('blocks/hero', $this->compose($attributes, $content, $block));
    }
}
