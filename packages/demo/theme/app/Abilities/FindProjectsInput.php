<?php

declare(strict_types=1);

namespace Demo\Abilities;

/**
 * The input of FindProjects. Its constructor is the JSON Schema of the input: a
 * parameter with no default is required, and the text of its `@param` tag is the
 * description that an agent reads.
 */
final readonly class FindProjectsInput
{
    /**
     * @param int|null $year The year of the projects, for example 2024. Null gives every year
     * @param int $limit The maximum number of projects
     */
    public function __construct(
        public ?int $year = null,
        public int $limit = 10,
    ) {}
}
