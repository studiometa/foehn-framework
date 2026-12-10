<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Console\Stubs;

use Tempest\Discovery\SkipDiscovery;

/**
 * The input of an ability. Its constructor is the JSON Schema of the input.
 *
 * A parameter with no default is required. The text of its `@param` tag is its
 * description: an agent reads it to fill the value. Give an `array` its item type in
 * the tag: `@param list<string> $tags`.
 */
#[SkipDiscovery]
final readonly class AbilityInputStub
{
    /**
     * @param string $query The words to search for in the titles and the content
     * @param int $limit The maximum number of results
     */
    public function __construct(
        public string $query,
        public int $limit = 10,
    ) {}
}
