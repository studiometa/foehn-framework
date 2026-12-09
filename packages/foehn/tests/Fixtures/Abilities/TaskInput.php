<?php

declare(strict_types=1);

namespace Tests\Fixtures\Abilities;

use Tests\Fixtures\Abilities\Author as Writer;

/**
 * Every type DtoSchema maps, in one DTO.
 */
final readonly class TaskInput
{
    /**
     * @param array<string, int> $counts How many of each kind
     * @param list<Writer> $reviewers
     */
    public function __construct(
        /**
         * The title of the task.
         *
         * Shown in listings.
         */
        public string $title,
        public int $points,
        public float $ratio,
        public bool $done,
        public Priority $priority,
        public Writer $author,
        /** @var list<string> */
        public array $tags,
        public array $counts,
        public array $reviewers,
        public ?string $note = null,
        public Level $level = Level::One,
        /** @var Priority[] */
        public array $history = [],
        public int $limit = 10,
    ) {}
}
