<?php

/**
 * Benchmark content, run by setup.sh with `wp eval-file`.
 *
 * Deterministic: fixed titles, slugs, text and dates, and no random value. Each
 * run deletes the posts and pages first, so a second run gives the same content.
 */

declare(strict_types=1);

if (!defined('WP_CLI')) {
    exit(1);
}

const BENCH_POSTS = 50;

const BENCH_CATEGORIES = [
    'news' => 'News',
    'guides' => 'Guides',
    'releases' => 'Releases',
    'opinion' => 'Opinion',
];

const BENCH_PARAGRAPHS = [
    'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Integer posuere erat a ante venenatis dapibus posuere velit aliquet. Cras mattis consectetur purus sit amet fermentum. Donec ullamcorper nulla non metus auctor fringilla.',
    'Maecenas faucibus mollis interdum. Vestibulum id ligula porta felis euismod semper. Nullam quis risus eget urna mollis ornare vel eu leo. Praesent commodo cursus magna, vel scelerisque nisl consectetur et.',
    'Aenean lacinia bibendum nulla sed consectetur. Fusce dapibus, tellus ac cursus commodo, tortor mauris condimentum nibh, ut fermentum massa justo sit amet risus. Etiam porta sem malesuada magna mollis euismod.',
    'Curabitur blandit tempus porttitor. Morbi leo risus, porta ac consectetur ac, vestibulum at eros. Sed posuere consectetur est at lobortis. Cum sociis natoque penatibus et magnis dis parturient montes, nascetur ridiculus mus.',
    'Nulla vitae elit libero, a pharetra augue. Donec sed odio dui. Duis mollis, est non commodo luctus, nisi erat porttitor ligula, eget lacinia odio sem nec elit. Vivamus sagittis lacus vel augue laoreet rutrum faucibus dolor auctor.',
];

$paragraphs = static function (int $offset, int $count): string {
    $blocks = [];

    for ($i = 0; $i < $count; $i++) {
        $text = BENCH_PARAGRAPHS[($offset + $i) % count(BENCH_PARAGRAPHS)];
        $blocks[] = "<!-- wp:paragraph -->\n<p>{$text}</p>\n<!-- /wp:paragraph -->";
    }

    return implode("\n\n", $blocks);
};

// A clean slate: every post, page and revision, whatever its status.
$existing = get_posts([
    'post_type' => ['post', 'page', 'revision', 'wp_navigation'],
    'post_status' => 'any',
    'numberposts' => -1,
    'fields' => 'ids',
]);

foreach ($existing as $id) {
    wp_delete_post((int) $id, true);
}

// Categories, in a fixed order.
$categoryIds = [];

foreach (BENCH_CATEGORIES as $slug => $name) {
    $term = get_term_by('slug', $slug, 'category');
    $categoryIds[] = $term instanceof WP_Term ? $term->term_id : (int) wp_insert_term($name, 'category', [
            'slug' => $slug,
        ])['term_id'];
}

// Posts: one each day from 2026-01-01, so the order of every listing is fixed.
for ($n = 1; $n <= BENCH_POSTS; $n++) {
    $number = str_pad((string) $n, 2, '0', STR_PAD_LEFT);
    $date = gmdate('Y-m-d H:i:s', gmmktime(9, 0, 0, 1, $n, 2026));

    $id = wp_insert_post([
        'post_type' => 'post',
        'post_status' => 'publish',
        'post_author' => 1,
        'post_title' => "Benchmark post {$number}",
        'post_name' => "benchmark-post-{$number}",
        'post_excerpt' => BENCH_PARAGRAPHS[$n % count(BENCH_PARAGRAPHS)],
        'post_content' => $paragraphs($n, 5),
        'post_date' => $date,
        'post_date_gmt' => $date,
        'post_category' => [$categoryIds[($n - 1) % count($categoryIds)]],
        'comment_status' => 'closed',
        'ping_status' => 'closed',
    ], true);

    if (is_wp_error($id)) {
        WP_CLI::error($id->get_error_message());
    }
}

// One page.
wp_insert_post([
    'post_type' => 'page',
    'post_status' => 'publish',
    'post_author' => 1,
    'post_title' => 'About',
    'post_name' => 'about',
    'post_content' => $paragraphs(0, 3),
    'post_date' => '2026-01-01 08:00:00',
    'post_date_gmt' => '2026-01-01 08:00:00',
    'comment_status' => 'closed',
    'ping_status' => 'closed',
]);

update_option('blogname', 'Foehn benchmark');
update_option('blogdescription', 'A fixed site for HTTP benchmarks');
update_option('show_on_front', 'posts');
update_option('posts_per_page', 10);
update_option('default_comment_status', 'closed');

WP_CLI::success(sprintf('%d posts, 1 page and %d categories.', BENCH_POSTS, count($categoryIds)));
