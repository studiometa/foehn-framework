<?php

declare(strict_types=1);

namespace Tests\Fixtures\Abilities;

// @mago-format-ignore-next
use Tests\Fixtures\Abilities\{Author as Writer, Priority as Urgency, /* native types only */ Level as Rank};

/**
 * A DTO whose docblock types resolve through a group `use` import.
 *
 * The import stays grouped (the formatter would expand it), and its last member has
 * a comment that Docblock cannot read, so `Rank` is only for the native type.
 */
final readonly class GroupedImportsInput
{
    /**
     * @param list<Writer> $authors
     * @param list<Urgency> $priorities
     */
    public function __construct(
        public array $authors,
        public array $priorities,
        public Rank $level = Rank::One,
    ) {}
}
