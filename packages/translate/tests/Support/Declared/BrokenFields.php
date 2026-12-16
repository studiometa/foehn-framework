<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Tests\Support\Declared;

use RuntimeException;
use StoutLogic\AcfBuilder\FieldsBuilder;
use Studiometa\Foehn\Attributes\AsAcfFieldGroup;
use Studiometa\Foehn\Contracts\AcfFieldGroupInterface;

#[AsAcfFieldGroup(name: 'broken', title: 'Broken', location: ['post_type' => 'project'])]
final class BrokenFields implements AcfFieldGroupInterface
{
    public static function fields(): FieldsBuilder
    {
        throw new RuntimeException('The fields need a service.');
    }
}
