<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Places\Tests\Fixtures;

/**
 * A class with an optional dependency on a class that does not exist, as
 * `PlaceSearch` has on `SearchQuery` when studiometa/foehn-search is not installed.
 */
final readonly class OptionalSearchFixture
{
    public function __construct(
        // @phpstan-ignore class.notFound
        public ?\Studiometa\Foehn\Search\Query\NotInstalledSearchQuery $search = null,
    ) {}
}
