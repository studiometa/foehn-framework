<?php

declare(strict_types=1);

namespace Tests\Fixtures\Abilities;

final readonly class TaskResult
{
    /**
     * @param list<string> $tags
     */
    public function __construct(
        public string $title,
        public Priority $priority,
        public Author $author,
        public array $tags,
    ) {}
}
