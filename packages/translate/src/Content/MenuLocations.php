<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Content;

/**
 * The menu locations of the active theme.
 *
 * The locations that the theme registers are the first source. A theme may register them on `admin_init`, which
 * WP-CLI does not fire: no location is registered then. The locations that Polylang stores for the theme in its
 * option `nav_menus` (`[theme][location][language] = menu id`) are the second source, and the locations that
 * WordPress assigned a menu to are the third.
 */
final readonly class MenuLocations
{
    /**
     * @return list<string>
     */
    public static function all(): array
    {
        $locations = array_map(strval(...), array_keys(get_registered_nav_menus()));

        $all = array_values(array_unique([...$locations, ...self::stored(), ...self::assigned()]));

        // Polylang keeps a location for each language, `<location>___<code>`: it is the location of a language, not a location of the theme.
        return array_values(array_filter($all, static fn(string $location): bool => !str_contains($location, '___')));
    }

    /**
     * The locations in the option `nav_menus` of Polylang, for the active theme.
     *
     * @return list<string>
     */
    private static function stored(): array
    {
        /** @var object{options?: \ArrayAccess<string, mixed>|array<string, mixed>}|null $polylang */
        $polylang = function_exists('PLL') ? PLL() : null;
        $menus = $polylang->options['nav_menus'] ?? [];
        $theme = is_array($menus) ? $menus[get_stylesheet()] ?? [] : [];

        return is_array($theme) ? array_map(strval(...), array_keys($theme)) : [];
    }

    /**
     * The locations that WordPress assigned a menu to.
     *
     * @return list<string>
     */
    private static function assigned(): array
    {
        return array_map(strval(...), array_keys(get_nav_menu_locations()));
    }
}
