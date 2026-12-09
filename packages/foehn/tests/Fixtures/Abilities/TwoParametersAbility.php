<?php

declare(strict_types=1);

namespace Tests\Fixtures\Abilities;

use Studiometa\Foehn\Attributes\AsAbility;

#[AsAbility(name: 'test/two', label: 'Two', description: 'Takes two values.')]
final class TwoParametersAbility
{
    public function __invoke(SearchInput $input, SearchInput $other): void {}
}
