<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use StoutLogic\AcfBuilder\FieldsBuilder;
use Studiometa\Foehn\Acf\Layouts\AcfLayouts;
use Studiometa\Foehn\Attributes\AsAcfLayout;
use Studiometa\Foehn\Contracts\AcfLayoutInterface;
use Studiometa\Foehn\Contracts\Arrayable;

/**
 * A layout with a flexible content field of its own, whose layouts are a quote and a block.
 */
#[AsAcfLayout(name: 'columns', title: 'Columns', template: 'flexible/two-columns')]
final class NestingAcfLayoutFixture implements AcfLayoutInterface
{
    public static function fields(): FieldsBuilder
    {
        $builder = new FieldsBuilder('columns');
        $builder
            ->addFlexibleContent('items')
            ->addLayouts(AcfLayouts::of(AcfLayoutFixture::class, AcfBlockFixture::class));

        return $builder;
    }

    public function compose(array $layout, array $fields): array|Arrayable
    {
        return $fields;
    }
}
