<?php

declare(strict_types=1);

namespace Tests\Fixtures\Abilities;

use Studiometa\Foehn\Attributes\AsAbility;

#[AsAbility(name: 'test/search', label: 'Search', description: 'Finds things.')]
final class SearchAbility
{
    /**
     * @return list<string>
     */
    public function __invoke(SearchInput $input): array
    {
        return array_fill(0, $input->limit, $input->query);
    }
}
