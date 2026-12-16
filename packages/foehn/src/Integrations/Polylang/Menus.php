<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Integrations\Polylang;

/**
 * What Polylang knows about navigation menus: the menu of each theme location in each language, and the links of
 * the site in each language. {@see Polylang} gives it to the `MultilingualWriter` contract.
 *
 * Polylang keeps the menus in its option `nav_menus`, as `[theme][location][language] = menu id`.
 */
final readonly class Menus
{
    public function __construct(
        private string $defaultLanguage,
    ) {}

    public function menu(string $location, string $code): int
    {
        /** @var object{options?: \ArrayAccess<string, mixed>|array<string, mixed>}|null $polylang */
        $polylang = function_exists('PLL') ? PLL() : null;
        $menus = $polylang->options['nav_menus'] ?? [];
        $stored = is_array($menus) ? $menus[get_stylesheet()][$location][$code] ?? 0 : 0;

        if (is_numeric($stored) && (int) $stored > 0) {
            return (int) $stored;
        }

        // Polylang stores nothing until a person saves the menus once: the menu of the default language is then
        // the one that WordPress assigned to the location.
        if ($code !== $this->defaultLanguage) {
            return 0;
        }

        return (int) (get_nav_menu_locations()[$location] ?? 0);
    }

    public function setMenu(string $location, string $code, int $menuId): bool
    {
        /** @var object{options?: object{get: callable, set: callable, save: callable}}|null $polylang */
        $polylang = function_exists('PLL') ? PLL() : null;
        $options = $polylang->options ?? null;

        if (!is_object($options)) {
            return false;
        }

        // The same option as the screen of the menu locations: Polylang checks the languages and stores it.
        // @mago-expect analysis:ambiguous-object-method-access
        $stored = $options->get('nav_menus');
        /** @var array<string, array<string, array<string, int>>> $menus */
        $menus = is_array($stored) ? $stored : [];
        $menus[get_stylesheet()][$location][$code] = $menuId;

        // @mago-expect analysis:ambiguous-object-method-access
        $options->set('nav_menus', $menus);
        // @mago-expect analysis:ambiguous-object-method-access
        $options->save();

        // @mago-expect analysis:ambiguous-object-method-access
        $stored = $options->get('nav_menus');

        return is_array($stored) && ($stored[get_stylesheet()][$location][$code] ?? 0) === $menuId;
    }

    public function urlIn(string $url, string $code): string
    {
        /** @var object{model?: object, links_model?: object}|null $polylang */
        $polylang = function_exists('PLL') ? PLL() : null;
        $model = $polylang->model ?? null;
        $links = $polylang->links_model ?? null;

        if (!is_object($model) || !is_object($links)) {
            return $url;
        }

        // @mago-expect analysis:ambiguous-object-method-access
        $language = $model->get_language($code);

        if (!is_object($language)) {
            return $url;
        }

        // @mago-expect analysis:ambiguous-object-method-access
        $switched = $links->switch_language_in_link($url, $language);

        return is_string($switched) && $switched !== '' ? $switched : $url;
    }
}
