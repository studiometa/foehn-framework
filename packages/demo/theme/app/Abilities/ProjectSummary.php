<?php

declare(strict_types=1);

namespace Demo\Abilities;

/**
 * One project in the output of FindProjects. Its constructor is the JSON Schema of
 * one item of the output.
 */
final readonly class ProjectSummary
{
    /**
     * @param list<string> $series The names of the series of the project
     */
    public function __construct(
        public int $id,
        public string $title,
        public ?int $year,
        public array $series,
        public string $link,
    ) {}
}
