<?php

declare(strict_types=1);

namespace Demo\Blocks;

use StoutLogic\AcfBuilder\FieldsBuilder;
use Studiometa\Foehn\Attributes\AsAcfBlock;
use Studiometa\Foehn\Contracts\AcfBlockInterface;
use Studiometa\Foehn\Contracts\ViewEngineInterface;

/**
 * Key figure — an ACF block, from studiometa/foehn-acf, that is also a layout of the
 * `sections` field of a page.
 *
 * The same class serves the block editor and the flexible content field: same fields,
 * same `compose()`, same template. ACF blocks and flexible content need ACF Pro, so on
 * the free ACF plugin of the demo, neither the block nor the field registers.
 */
#[AsAcfBlock(
    name: 'key-figure',
    title: 'Key figure',
    category: 'text',
    icon: 'chart-bar',
    description: 'A number and what it counts.',
)]
final readonly class KeyFigureBlock implements AcfBlockInterface
{
    public function __construct(
        private ViewEngineInterface $view,
    ) {}

    public static function fields(): FieldsBuilder
    {
        $fields = new FieldsBuilder('key_figure');
        // The settings `translation` are strings: this class is an ACF block too, and ACF gets the fields as they are.
        // The caption is text. The German page gets a translation when it is created, and then owns it (see
        // PageSectionsFields). The figure, like "1 200 km", is copied with it.
        $fields->addText('figure', [
            'label' => 'Figure',
            'instructions' => 'For example 120 or 1 200 km.',
            'translation' => 'copy-once',
        ]);
        $fields->addText('caption', ['label' => 'What it counts', 'translation' => 'translate-once']);

        return $fields;
    }

    /**
     * @param array<string, mixed> $block
     * @param array<string, mixed> $fields
     * @return array<string, string>
     */
    public function compose(array $block, array $fields): array
    {
        return [
            'figure' => trim((string) ($fields['figure'] ?? '')),
            'caption' => trim((string) ($fields['caption'] ?? '')),
        ];
    }

    /**
     * @param array<string, mixed> $context
     */
    public function render(array $context, bool $isPreview = false): string
    {
        return $this->view->render('blocks/key-figure', $context);
    }
}
