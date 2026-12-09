<?php

declare(strict_types=1);

namespace Tests\Fixtures\Abilities;

use Studiometa\Foehn\Attributes\AsAbility;

#[AsAbility(name: 'test/site-name', label: 'Site name', description: 'Returns the name of the site.', category: 'user')]
final class SiteNameAbility
{
    public function __invoke(): string
    {
        return 'Acme';
    }
}
