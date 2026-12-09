<?php

declare(strict_types=1);

namespace Tests\Fixtures\Abilities;

use Studiometa\Foehn\Attributes\AsAbility;

#[AsAbility(name: 'test/mixed', label: 'Mixed', description: 'Takes anything.')]
final class MixedInputAbility
{
    public function __invoke(MixedInput $input): void {}
}
