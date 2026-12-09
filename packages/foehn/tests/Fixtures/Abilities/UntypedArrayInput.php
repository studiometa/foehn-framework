<?php

declare(strict_types=1);

namespace Tests\Fixtures\Abilities;

final readonly class UntypedArrayInput
{
    public function __construct(
        public array $ids,
    ) {}
}
