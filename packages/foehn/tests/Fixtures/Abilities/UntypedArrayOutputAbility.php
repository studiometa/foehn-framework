<?php

declare(strict_types=1);

namespace Tests\Fixtures\Abilities;

use Studiometa\Foehn\Attributes\AsAbility;

#[AsAbility(name: 'test/untyped-output', label: 'Untyped output', description: 'Returns an array.')]
final class UntypedArrayOutputAbility
{
    public function __invoke(): array
    {
        return [];
    }
}
