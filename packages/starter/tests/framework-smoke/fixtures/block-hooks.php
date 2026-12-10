<?php

declare(strict_types=1);

/**
 * The content of a post with a separator, through `the_content`, as a theme prints it.
 *
 * `SmokeHookedBlock` declares `blockHooks: ['core/separator' => 'after']`. WordPress
 * runs the Block Hooks API on post content in a `the_content` filter, before
 * `do_blocks()`, so the hooked block renders after the separator.
 *
 * Run by `BlockHooksTest` through `wp eval-file`. One line of output, because
 * `Site::wp()` hands back the last line of a command.
 */

$id = wp_insert_post([
    'post_title' => 'Smoke block hooks',
    'post_status' => 'publish',
    'post_content' => '<!-- wp:separator --><hr class="wp-block-separator has-alpha-channel-opacity"/><!-- /wp:separator -->',
]);

$GLOBALS['post'] = get_post($id);
setup_postdata($GLOBALS['post']);

$html = apply_filters('the_content', get_the_content());

wp_reset_postdata();
wp_delete_post($id, true);

echo str_replace("\n", '', $html);
