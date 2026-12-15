<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use StoutLogic\AcfBuilder\FieldsBuilder;
use Studiometa\Foehn\Acf\Layouts\AcfLayouts;
use Studiometa\Foehn\Attributes\AsAcfLayout;
use Studiometa\Foehn\Contracts\AcfLayoutInterface;
use Studiometa\Foehn\Contracts\Arrayable;

/**
 * Invalid: a layout whose flexible content field accepts the layout itself.
 */
#[AsAcfLayout(name: 'loop', title: 'Loop')]
final class SelfNestingAcfLayoutFixture implements AcfLayoutInterface
{
    public static function fields(): FieldsBuilder
    {
        $builder = new FieldsBuilder('loop');
        $builder->addFlexibleContent('items')->addLayouts(AcfLayouts::of(self::class));

        return $builder;
    }

    public function compose(array $layout, array $fields): array|Arrayable
    {
        return $fields;
    }
}
