<?php

declare(strict_types=1);

namespace Tests\Fixtures\Abilities;

final readonly class Node
{
    /**
     * @param list<Node> $children
     */
    public function __construct(
        public array $children = [],
    ) {}
}
