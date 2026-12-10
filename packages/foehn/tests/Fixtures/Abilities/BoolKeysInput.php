<?php

declare(strict_types=1);

namespace Tests\Fixtures\Abilities;

final readonly class BoolKeysInput
{
    /**
     * @param array<bool, string> $byFlag
     */
    public function __construct(
        public array $byFlag,
    ) {}
}
