<?php

declare(strict_types=1);

namespace Tests\Fixtures\Abilities;

final readonly class NotArrayDocInput
{
    public function __construct(
        /** @var string */
        public array $values,
    ) {}
}
