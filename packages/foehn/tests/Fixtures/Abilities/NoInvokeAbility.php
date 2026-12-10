<?php

declare(strict_types=1);

namespace Tests\Fixtures\Abilities;

use Studiometa\Foehn\Attributes\AsAbility;

#[AsAbility(name: 'test/no-invoke', label: 'No invoke', description: 'Has no __invoke().')]
final class NoInvokeAbility {}
