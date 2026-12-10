<?php

declare(strict_types=1);

namespace Demo\Blocks;

use Studiometa\Foehn\Attributes\AsBlock;
use Studiometa\Foehn\Contracts\BlockInterface;
use Studiometa\Foehn\Contracts\ViewEngineInterface;
use WP_Block;

/**
 * Photo licence — a block that WordPress inserts by itself, with a block hook.
 *
 * `blockHooks` puts it after each contact sheet, in post content, templates and
 * patterns, with no edit of the content. WordPress inserts it with the default
 * values of its attributes, so each attribute has a default. An author can remove it
 * from one post in the "Plugins" panel of the contact sheet.
 */
#[AsBlock(
    name: 'theme/photo-licence',
    title: 'Photo licence',
    category: 'text',
    icon: 'privacy',
    description: 'A note on the use of the photographs. WordPress inserts it after each contact sheet.',
    keywords: ['licence', 'copyright', 'credit'],
    blockHooks: ['theme/contact-sheet' => 'after'],
)]
final readonly class PhotoLicenceBlock implements BlockInterface
{
    public function __construct(
        private ViewEngineInterface $view,
    ) {}

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function attributes(): array
    {
        return [
            'text' => [
                'type' => 'string',
                'default' => 'All photographs © the studio. Ask before you use them.',
                'control' => 'textarea',
                'label' => 'Text',
            ],
        ];
    }

    /**
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    public function compose(array $attributes, string $content, WP_Block $block): array
    {
        return [
            'text' => (string) ($attributes['text'] ?? ''),
        ];
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function render(array $attributes, string $content, WP_Block $block): string
    {
        return $this->view->render('blocks/photo-licence', $this->compose($attributes, $content, $block));
    }
}
