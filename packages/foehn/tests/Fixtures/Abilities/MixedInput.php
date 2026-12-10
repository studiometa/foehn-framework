<?php

declare(strict_types=1);

namespace Tests\Fixtures\Abilities;

final readonly class MixedInput
{
    public function __construct(
        public mixed $value,
    ) {}
}
