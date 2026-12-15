<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use StoutLogic\AcfBuilder\FieldsBuilder;
use Studiometa\Foehn\Attributes\AsAcfLayout;
use Studiometa\Foehn\Contracts\AcfLayoutInterface;
use Studiometa\Foehn\Contracts\Arrayable;

#[AsAcfLayout(name: 'quote', title: 'Quote')]
final class AcfLayoutFixture implements AcfLayoutInterface
{
    public static function fields(): FieldsBuilder
    {
        $builder = new FieldsBuilder('a_builder_name_that_is_not_stored');
        $builder->addTextarea('text');
        $builder->addText('source');

        return $builder;
    }

    public function compose(array $layout, array $fields): array|Arrayable
    {
        return [
            'text' => strtoupper((string) ($fields['text'] ?? '')),
            'source' => $fields['source'] ?? '',
        ];
    }
}
