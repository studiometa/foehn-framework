<?php

declare(strict_types=1);

namespace App\Blocks;

use StoutLogic\AcfBuilder\FieldsBuilder;
use Studiometa\Foehn\Attributes\AsAcfBlock;
use Studiometa\Foehn\Contracts\AcfBlockInterface;
use Studiometa\Foehn\Contracts\Arrayable;
use Studiometa\Foehn\Contracts\ViewEngineInterface;

/**
 * An ACF block that is also a flexible content layout. `AcfLayoutsTest` copies it to
 * `theme/app/Blocks/`.
 */
#[AsAcfBlock(name: 'smoke-banner', title: 'Smoke banner')]
final readonly class SmokeBannerBlock implements AcfBlockInterface
{
    public function __construct(
        private ViewEngineInterface $view,
    ) {}

    public static function fields(): FieldsBuilder
    {
        $fields = new FieldsBuilder('smoke-banner');
        $fields->addText('title');

        return $fields;
    }

    public function compose(array $block, array $fields): array|Arrayable
    {
        return ['title' => $fields['title'] ?? ''];
    }

    public function render(array $context, bool $isPreview = false): string
    {
        return $this->view->render('blocks/smoke-banner', $context);
    }
}
