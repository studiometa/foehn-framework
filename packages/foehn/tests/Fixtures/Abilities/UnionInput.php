<?php

declare(strict_types=1);

namespace Tests\Fixtures\Abilities;

final readonly class UnionInput
{
    public function __construct(
        public int|string $either,
    ) {}
}
