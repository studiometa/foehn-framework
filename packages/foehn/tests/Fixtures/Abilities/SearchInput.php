<?php

declare(strict_types=1);

namespace Tests\Fixtures\Abilities;

final readonly class SearchInput
{
    public function __construct(
        public string $query = '',
        public int $limit = 5,
    ) {}
}
