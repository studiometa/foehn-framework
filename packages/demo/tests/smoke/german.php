<?php

declare(strict_types=1);

/**
 * What tests/smoke/german.sh reads from WordPress: the state of the French content, and the
 * URLs of one project in each language. One `key=value` on each line.
 *
 *     ddev exec 'cd /var/www/html && wp eval-file tests/smoke/german.php'
 *     french-hash=0a1b…
 *     french-posts=64
 *     french-machine=0
 *     german-posts=62
 *     german-machine=62
 *     english-project=https://…/projects/corridors/
 *     german-project=https://…/de/projects/…/
 *
 * French is the translation of a person. The hash covers every French post (the fields, and the
 * meta without the lock of the editor), every French term and the items of the French menus, so that
 * a run that changes one word of the French site changes the hash.
 */

use Studiometa\Foehn\Translate\Content\ContentMeta;

// A testimonial is not public, and it has a German translation too. An attachment has no language,
// and a job (the placeholder color of a photograph) writes its meta at any time.
$types = array_values(array_diff(array_unique([...get_post_types(['public' => true]), 'testimonial']), ['attachment']));
$posts = static fn(string $language): array => get_posts([
    'post_type' => [...$types, 'nav_menu_item'],
    'post_status' => 'any',
    'numberposts' => -1,
    'orderby' => 'ID',
    'order' => 'ASC',
    'lang' => $language,
    'suppress_filters' => false,
]);

$machine = static fn(array $list): int => count(array_filter(
    $list,
    static fn(WP_Post $post): bool => (string) get_post_meta($post->ID, ContentMeta::AI_TRANSLATED, true) !== '',
));

$french = $posts('fr');
$rows = [];

foreach ($french as $post) {
    $meta = get_post_meta($post->ID);
    unset($meta['_edit_lock'], $meta['_edit_last']);
    ksort($meta);
    $rows[] = [$post->ID, $post->post_title, $post->post_content, $post->post_excerpt, $post->post_status, $post->post_name, $meta];
}

// A term of French and a term of English can have the same name: sort by ID, or the order changes between two reads.
$terms = get_terms([
    'taxonomy' => get_taxonomies(['public' => true]),
    'hide_empty' => false,
    'lang' => 'fr',
    'orderby' => 'term_id',
    'order' => 'ASC',
]);

foreach (is_array($terms) ? $terms : [] as $term) {
    $rows[] = [$term->term_id, $term->name, $term->slug, $term->description, get_term_meta($term->term_id)];
}

// The menus of French have no language of their own: Polylang maps a location and a language to a menu.
$polylang = get_option('polylang');

foreach ((array) ($polylang['nav_menus'][get_stylesheet()] ?? []) as $location => $menus) {
    $menu = (int) ($menus['fr'] ?? 0);

    foreach ($menu > 0 ? (wp_get_nav_menu_items($menu) ?: []) : [] as $item) {
        $rows[] = [$location, $item->ID, $item->title, $item->url, $item->menu_item_parent];
    }
}

$german = $posts('de');

$project = get_page_by_path('corridors', OBJECT, 'project');
$translation = $project instanceof WP_Post ? (int) pll_get_post($project->ID, 'de') : 0;

printf("french-hash=%s\n", md5(serialize($rows)));
printf("french-posts=%d\n", count($french));
printf("french-machine=%d\n", $machine($french));
printf("german-posts=%d\n", count($german));
printf("german-machine=%d\n", $machine($german));
printf("english-project=%s\n", $project instanceof WP_Post ? get_permalink($project) : '');
printf("german-project=%s\n", $translation > 0 ? get_permalink($translation) : '');
