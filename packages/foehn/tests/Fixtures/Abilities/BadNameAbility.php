<?php

declare(strict_types=1);

namespace Tests\Fixtures\Abilities;

use Studiometa\Foehn\Attributes\AsAbility;

#[AsAbility(name: 'Test/Bad Name', label: 'Bad', description: 'A bad name.')]
final class BadNameAbility
{
    public function __invoke(): void {}
}
