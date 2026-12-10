<?php

declare(strict_types=1);

namespace Tests\Fixtures\Abilities;

use Studiometa\Foehn\Attributes\AsAbility;

#[AsAbility(name: 'test/untyped-array', label: 'Untyped array', description: 'Takes an array.')]
final class UntypedArrayAbility
{
    public function __invoke(UntypedArrayInput $input): void {}
}
