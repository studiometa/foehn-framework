<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Discovery;

use Studiometa\Foehn\Attributes\AsBlockVariation;
use Studiometa\Foehn\Attributes\AsDiscovery;
use Studiometa\Foehn\Discovery\Concerns\IsWpDiscovery;
use Tempest\Discovery\Discovery;
use Tempest\Discovery\DiscoveryLocation;
use Tempest\Reflection\ClassReflector;

/**
 * Discovers #[AsBlockVariation] attributes and adds the variations to their block
 * type through the `get_block_type_variations` filter.
 *
 * `WP_Block_Type::get_variations()` applies the filter each time WordPress reads the
 * variations: for the editor, which gets them with the other block settings from the
 * server, and for the REST API. The filter adds to the variations that the block
 * type already has. The variations are ordered by class name, and the variations of
 * one class keep the order of their attributes.
 */
#[AsDiscovery(phase: DiscoveryPhase::Main)]
final class BlockVariationDiscovery implements Discovery
{
    use IsWpDiscovery;

    /**
     * Discover block variation attributes on a class.
     */
    public function discover(DiscoveryLocation $location, ClassReflector $class): void
    {
        if (!$this->isConcrete($class)) {
            return;
        }

        foreach ($class->getReflection()->getAttributes(AsBlockVariation::class) as $reflected) {
            $this->addItem($location, [
                'attribute' => $reflected->newInstance(),
                'className' => $class->getName(),
            ]);
        }
    }

    /**
     * Apply discovered block variations by hooking them into their block types.
     */
    public function apply(): void
    {
        $variations = $this->variations();

        if ($variations === []) {
            return;
        }

        add_filter(
            'get_block_type_variations',
            static fn(array $existing, object $blockType): array => [
                ...$existing,
                ...($variations[$blockType->name ?? ''] ?? []),
            ],
            10,
            2,
        );
    }

    /**
     * The discovered variations, by block name, ordered by class name.
     *
     * Scan order is filesystem order, and a restored cache replays the order it was
     * written in, so neither is an order the inserter can show. The sort is stable.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function variations(): array
    {
        /** @var list<array{attribute: AsBlockVariation, className: class-string}> $items */
        $items = iterator_to_array($this->getItems(), false);

        usort($items, static fn(array $a, array $b): int => strcmp($a['className'], $b['className']));

        $variations = [];

        foreach ($items as $item) {
            $variations[$item['attribute']->block][] = $item['attribute']->toVariation();
        }

        return $variations;
    }
}
