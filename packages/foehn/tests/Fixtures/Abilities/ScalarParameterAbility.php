<?php

declare(strict_types=1);

namespace Tests\Fixtures\Abilities;

use Studiometa\Foehn\Attributes\AsAbility;

#[AsAbility(name: 'test/scalar', label: 'Scalar', description: 'Takes a string.')]
final class ScalarParameterAbility
{
    public function __invoke(string $input): void {}
}
