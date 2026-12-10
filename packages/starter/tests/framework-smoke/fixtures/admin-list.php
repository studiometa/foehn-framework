<?php

declare(strict_types=1);

/**
 * The #[AsAdminColumn] and #[AsAdminFilter] declarations, on the real list table.
 *
 * The fixture class goes through `AdminListDiscovery` as a theme model does, so the
 * hooks are the real ones. The current screen is the list of the post type, which
 * also makes `is_admin()` true, as on `edit.php`. The columns and the row come from
 * `WP_Posts_List_Table`, the dropdown from `restrict_manage_posts`, and the posts
 * from a main query, which `pre_get_posts` filters and sorts.
 *
 * Run by `AdminListTest` through `wp eval-file`. One line of JSON, because
 * `Site::wp()` hands back the last line of a command.
 */

use Studiometa\Foehn\Attributes\AsAdminColumn;
use Studiometa\Foehn\Attributes\AsAdminFilter;
use Studiometa\Foehn\Attributes\AsPostType;
use Studiometa\Foehn\Discovery\AdminListDiscovery;
use Studiometa\Foehn\Discovery\DiscoveryProblems;
use Tempest\Discovery\DiscoveryLocation;
use Tempest\Reflection\ClassReflector;

#[AsPostType(name: 'smoke_admin_list', singular: 'Smoke', plural: 'Smokes')]
#[AsAdminColumn(key: 'smoke_price', label: 'Price', meta: 'smoke_price', sortable: true, numeric: true)]
#[AsAdminFilter(
    key: 'smoke_color',
    label: 'All colors',
    options: ['red' => 'Red', 'blue' => 'Blue'],
    meta: 'smoke_color',
)]
final class SmokeAdminListModel {}

require_once ABSPATH . 'wp-admin/includes/admin.php';

register_post_type('smoke_admin_list', ['public' => false, 'show_ui' => true]);

wp_set_current_user((int) get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID'])[0]);
set_current_screen('edit-smoke_admin_list');

$discovery = new AdminListDiscovery(new DiscoveryProblems());
$discovery->discover(new DiscoveryLocation('Smoke\\', __DIR__), new ClassReflector(SmokeAdminListModel::class));
$discovery->apply();

/** @var array<string, int> $ids */
$ids = [];

foreach (['Smoke A' => ['30', 'red'], 'Smoke B' => ['5', 'blue'], 'Smoke C' => [null, 'red']] as $title => $meta) {
    $ids[$title] = wp_insert_post([
        'post_type' => 'smoke_admin_list',
        'post_title' => $title,
        'post_status' => 'publish',
    ]);

    if ($meta[0] !== null) {
        update_post_meta($ids[$title], 'smoke_price', $meta[0]);
    }

    update_post_meta($ids[$title], 'smoke_color', $meta[1]);
}

/**
 * The titles a main query of the list returns, for a request.
 *
 * @param array<string, string> $request The URL parameters, as `$_GET`
 * @param array<string, mixed> $vars
 * @return list<string>
 */
function smokeAdminListTitles(array $request, array $vars): array
{
    $_GET = $request;
    $query = new WP_Query();
    // What makes is_main_query() true.
    $GLOBALS['wp_the_query'] = $query;
    $posts = $query->query(['post_type' => 'smoke_admin_list', 'posts_per_page' => -1, ...$vars]);
    $_GET = [];

    return array_map(static fn(WP_Post $post): string => $post->post_title, $posts);
}

$table = _get_list_table('WP_Posts_List_Table', ['screen' => 'edit-smoke_admin_list']);

ob_start();
$table->single_row(get_post($ids['Smoke A']));
$row = (string) ob_get_clean();

ob_start();
do_action('restrict_manage_posts', 'smoke_admin_list', 'top');
$filters = (string) ob_get_clean();

$result = [
    'headers' => array_keys(get_column_headers('edit-smoke_admin_list')),
    'sortable' => array_keys(apply_filters('manage_edit-smoke_admin_list_sortable_columns', [])),
    'cell' => preg_match('/<td class=["\']smoke_price column-smoke_price["\'][^>]*>30<\/td>/', $row) === 1,
    'dropdown' => str_contains($filters, '<select name="smoke_color" id="filter-by-smoke_color">'),
    'filtered' => smokeAdminListTitles(['smoke_color' => 'red'], ['orderby' => 'title', 'order' => 'ASC']),
    'unknown' => smokeAdminListTitles(['smoke_color' => 'green'], ['orderby' => 'title', 'order' => 'ASC']),
    'ascending' => smokeAdminListTitles([], ['orderby' => 'smoke_price', 'order' => 'ASC']),
    'descending' => smokeAdminListTitles([], ['orderby' => 'smoke_price', 'order' => 'DESC']),
];

foreach ($ids as $id) {
    wp_delete_post($id, true);
}

echo wp_json_encode($result);
