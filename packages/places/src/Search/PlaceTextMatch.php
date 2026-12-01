<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Places\Search;

use Studiometa\Foehn\Places\Models\Place;
use Studiometa\Foehn\Search\Query\SearchQuery;

/**
 * The text match of one place search.
 *
 * The Loupe index of studiometa/foehn-search does it when the package is installed and
 * `place` has a search document: with typo tolerance, and in order of relevance. Else
 * it is a substring match without case. Without `q`, every place matches.
 */
final readonly class PlaceTextMatch
{
    /**
     * @param string|null $needle The lowercase text of a substring match
     * @param array<int, int>|null $ranks The rank of each place the index matched, by id
     */
    private function __construct(
        private ?string $needle = null,
        private ?array $ranks = null,
    ) {}

    public static function for(?string $q, ?SearchQuery $search): self
    {
        if ($q === null) {
            return new self();
        }

        $ids = $search?->idsOf(Place::POST_TYPE, $q);

        return $ids === null ? new self(needle: mb_strtolower($q)) : new self(ranks: array_flip($ids));
    }

    /**
     * Whether the index did the match, so the places have an order of relevance.
     */
    public function isRanked(): bool
    {
        return $this->ranks !== null;
    }

    /**
     * Whether a place matches.
     *
     * @param string $text The lowercase text of the place, for a substring match
     */
    public function matches(int $id, string $text): bool
    {
        if ($this->ranks !== null) {
            return array_key_exists($id, $this->ranks);
        }

        return $this->needle === null || str_contains($text, $this->needle);
    }

    /**
     * The ids in order of relevance when the index did the match, else as they are.
     *
     * @param list<int> $ids
     * @return list<int>
     */
    public function sort(array $ids): array
    {
        $ranks = $this->ranks;

        if ($ranks !== null) {
            usort($ids, static fn(int $a, int $b): int => $ranks[$a] <=> $ranks[$b]);
        }

        return $ids;
    }
}
