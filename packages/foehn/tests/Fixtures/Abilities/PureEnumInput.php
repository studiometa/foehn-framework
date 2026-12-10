<?php

declare(strict_types=1);

namespace Tests\Fixtures\Abilities;

final readonly class PureEnumInput
{
    public function __construct(
        public Mood $mood,
    ) {}
}
