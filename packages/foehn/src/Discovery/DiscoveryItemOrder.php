<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Discovery;

use Tempest\Discovery\DiscoveryItems;

/**
 * The order in which the items of a discovery register.
 *
 * Tempest scans a location with `scandir()` and no sort, so the items of one
 * location come in filesystem order, and a restored cache replays the order it
 * was written in. Two servers, or a cold request and a warm one, could then
 * register the same post types or hooks in a different order. Sorting the items
 * of each location by class name removes that difference.
 *
 * The order of the locations does not change: it comes from Composer and is the
 * same on each server, and a tie that the last discovered item wins (a template
 * controller, for example) keeps the project after its packages.
 *
 * @internal
 */
final class DiscoveryItemOrder
{
    /**
     * The item keys that hold the class an item comes from, in the order they are read.
     */
    private const array CLASS_KEYS = ['className', 'class', 'handlerClass'];

    /**
     * The same items, sorted by class name in each location.
     *
     * The sort is stable: the items of one class, such as the hook methods of a
     * class, keep the order of their declaration.
     */
    public static function byClassName(DiscoveryItems $items): DiscoveryItems
    {
        $sorted = [];

        foreach ($items->__serialize() as $path => $locationItems) {
            if (!is_array($locationItems)) {
                $sorted[$path] = $locationItems;

                continue;
            }

            $locationItems = array_values($locationItems);
            usort($locationItems, static fn(mixed $a, mixed $b): int => self::classOf($a) <=> self::classOf($b));
            $sorted[$path] = $locationItems;
        }

        return new DiscoveryItems($sorted);
    }

    /**
     * The class an item comes from, or an empty string when the item names none.
     */
    public static function classOf(mixed $item): string
    {
        if (is_string($item)) {
            return $item;
        }

        if (!is_array($item)) {
            return '';
        }

        foreach (self::CLASS_KEYS as $key) {
            if (is_string($item[$key] ?? null)) {
                return $item[$key];
            }
        }

        return '';
    }
}
