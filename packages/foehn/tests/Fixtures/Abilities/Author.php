<?php

declare(strict_types=1);

namespace Tests\Fixtures\Abilities;

final readonly class Author
{
    public function __construct(
        /** The name the author signs with. */
        public string $name,
        public ?string $email = null,
    ) {}
}
