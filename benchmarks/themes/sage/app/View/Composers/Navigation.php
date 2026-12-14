<?php

namespace App\View\Composers;

use Roots\Acorn\View\Composer;

/**
 * The menus of the header and the footer, with the classes and the link that
 * Timber gives (Timber\MenuItem). Starter: App\Menus\* and the `menus` context.
 */
class Navigation extends Composer
{
    /**
     * List of views served by this composer.
     *
     * @var array
     */
    protected static $views = [
        'sections.header',
        'sections.footer',
    ];

    /**
     * Data to be passed to the view before rendering.
     */
    public function with(): array
    {
        return (
            $this->view->name() === 'sections.header'
                ? ['headerItems' => $this->items('header')]
                : ['footerItems' => $this->items('footer'), 'legalItems' => $this->items('legal')]
        );
    }

    /**
     * The top-level items of the menu at a location. An empty list when no menu
     * is assigned.
     *
     * @return list<array{title: string, link: string, classes: string, external: bool}>
     */
    protected function items(string $location): array
    {
        $locations = get_nav_menu_locations();
        $items = isset($locations[$location]) ? wp_get_nav_menu_items($locations[$location]) : false;

        if (!is_array($items)) {
            return [];
        }

        _wp_menu_item_classes_by_context($items);
        $home = wp_parse_url(home_url(), PHP_URL_HOST);

        return collect($items)
            ->filter(fn($item) => (int) $item->menu_item_parent === 0)
            ->map(function ($item) use ($home) {
                $host = wp_parse_url($item->url, PHP_URL_HOST);
                $classes = array_filter((array) $item->classes);
                $classes[] = 'menu-item-' . $item->ID;

                return [
                    'title' => $item->title,
                    'link' => $item->url,
                    'classes' => implode(' ', array_unique($classes)),
                    'external' => is_string($host) && $host !== $home,
                ];
            })
            ->values()
            ->all();
    }
}
