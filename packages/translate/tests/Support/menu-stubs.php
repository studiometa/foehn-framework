<?php

declare(strict_types=1);

/**
 * The navigation menu functions that the menu translation calls, in memory.
 *
 * `$GLOBALS['wp_stub_menus']` holds the menu terms by id, and `$GLOBALS['wp_stub_menu_items']` the items of each menu
 * as WordPress gives them. `$GLOBALS['wp_stub_registered_menus']` is the list of the theme locations,
 * `$GLOBALS['wp_stub_url_posts']` gives the post id of a URL, and `$GLOBALS['wp_stub_create_menu']` or
 * `$GLOBALS['wp_stub_menu_item_error']` make the writes fail.
 */

/**
 * Empty the menus, the locations and the Polylang object of a test.
 */
function menuStubsReset(): void
{
    $GLOBALS['wp_stub_registered_menus'] = [];
    $GLOBALS['wp_stub_menus'] = [];
    $GLOBALS['wp_stub_menu_items'] = [];
    $GLOBALS['wp_stub_nav_menu_locations'] = [];
    $GLOBALS['wp_stub_url_posts'] = [];
    $GLOBALS['wp_stub_next_menu'] = 200;
    $GLOBALS['wp_stub_next_item'] = 500;
    unset($GLOBALS['polylang'], $GLOBALS['wp_stub_create_menu'], $GLOBALS['wp_stub_menu_item_allowed']);
}

if (!function_exists('get_registered_nav_menus')) {
    /**
     * @return array<string, string>
     */
    function get_registered_nav_menus(): array
    {
        return $GLOBALS['wp_stub_registered_menus'] ?? [];
    }
}

if (!function_exists('wp_get_nav_menu_object')) {
    function wp_get_nav_menu_object(int $menu): WP_Term|false
    {
        return $GLOBALS['wp_stub_menus'][$menu] ?? false;
    }
}

if (!function_exists('wp_get_nav_menu_items')) {
    /**
     * @return list<object>|false
     */
    function wp_get_nav_menu_items(int $menu): array|false
    {
        $items = $GLOBALS['wp_stub_menu_items'][$menu] ?? [];

        return $items === [] ? false : array_values($items);
    }
}

if (!function_exists('wp_create_nav_menu')) {
    function wp_create_nav_menu(string $name): int|WP_Error
    {
        wp_stub_record('wp_create_nav_menu', compact('name'));

        if (($GLOBALS['wp_stub_create_menu'] ?? null) instanceof WP_Error) {
            return $GLOBALS['wp_stub_create_menu'];
        }

        $id = $GLOBALS['wp_stub_next_menu'] = ($GLOBALS['wp_stub_next_menu'] ?? 200) + 1;
        $menu = new WP_Term();
        $menu->term_id = $id;
        $menu->name = $name;
        $menu->taxonomy = 'nav_menu';
        $GLOBALS['wp_stub_menus'][$id] = $menu;

        return $id;
    }
}

if (!function_exists('wp_delete_nav_menu')) {
    function wp_delete_nav_menu(int $menu): bool
    {
        wp_stub_record('wp_delete_nav_menu', compact('menu'));
        unset($GLOBALS['wp_stub_menus'][$menu], $GLOBALS['wp_stub_menu_items'][$menu]);

        return true;
    }
}

if (!function_exists('wp_update_nav_menu_item')) {
    /**
     * @param array<string, mixed> $args
     */
    function wp_update_nav_menu_item(int $menu, int $id, array $args): int|WP_Error
    {
        wp_stub_record('wp_update_nav_menu_item', compact('menu', 'id', 'args'));

        // A number of items that can be added before the failure, to fail on a later item.
        $allowed = $GLOBALS['wp_stub_menu_item_allowed'] ?? null;

        if ($allowed !== null && count(wp_stub_get_calls('wp_update_nav_menu_item')) > $allowed) {
            return new WP_Error('menu_item_error', 'The item is not saved.');
        }

        $id = $GLOBALS['wp_stub_next_item'] = ($GLOBALS['wp_stub_next_item'] ?? 500) + 1;
        $item = new stdClass();
        $item->ID = $item->db_id = $id;
        $item->menu_item_parent = (string) $args['menu-item-parent-id'];
        $item->menu_order = $args['menu-item-position'];
        $item->type = $args['menu-item-type'];
        $item->object = $args['menu-item-object'];
        $item->object_id = $args['menu-item-object-id'] ?: $id;
        $item->post_title = wp_unslash($args['menu-item-title']);
        $item->attr_title = wp_unslash($args['menu-item-attr-title']);
        $item->post_content = wp_unslash($args['menu-item-description']);
        $item->url = $args['menu-item-url'];
        $item->target = $args['menu-item-target'];
        $item->classes = $args['menu-item-classes'] === '' ? [''] : explode(' ', $args['menu-item-classes']);
        $item->xfn = $args['menu-item-xfn'];
        $GLOBALS['wp_stub_menu_items'][$menu][$id] = $item;

        return $id;
    }
}

if (!function_exists('wp_delete_post')) {
    function wp_delete_post(int $postId, bool $force = false): mixed
    {
        wp_stub_record('wp_delete_post', compact('postId', 'force'));

        foreach (array_keys($GLOBALS['wp_stub_menu_items'] ?? []) as $menu) {
            unset($GLOBALS['wp_stub_menu_items'][$menu][$postId]);
        }

        return true;
    }
}

if (!function_exists('url_to_postid')) {
    function url_to_postid(string $url): int
    {
        return $GLOBALS['wp_stub_url_posts'][$url] ?? 0;
    }
}
