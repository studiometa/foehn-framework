<?php

declare(strict_types=1);

namespace App\Layouts;

use App\Blocks\SmokeBannerBlock;
use StoutLogic\AcfBuilder\FieldsBuilder;
use Studiometa\Foehn\Acf\Layouts\AcfLayouts;
use Studiometa\Foehn\Attributes\AsAcfLayout;
use Studiometa\Foehn\Contracts\AcfLayoutInterface;
use Studiometa\Foehn\Contracts\Arrayable;

/**
 * A flexible content layout, with a flexible content field of its own whose layout is
 * an ACF block. `AcfLayoutsTest` copies it to `theme/app/Layouts/`.
 */
#[AsAcfLayout(name: 'smoke_quote', title: 'Smoke quote')]
final class SmokeQuoteLayout implements AcfLayoutInterface
{
    public static function fields(): FieldsBuilder
    {
        $fields = new FieldsBuilder('smoke_quote');
        $fields->addTextarea('text');
        $fields->addFlexibleContent('items')->addLayouts(AcfLayouts::of(SmokeBannerBlock::class));

        return $fields;
    }

    public function compose(array $layout, array $fields): array|Arrayable
    {
        return ['text' => strtoupper((string) ($fields['text'] ?? '')), 'items' => $fields['items'] ?? []];
    }
}
