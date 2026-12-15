<?php

declare(strict_types=1);

/**
 * The blocks the editor offers for a post, a page and a page with a page template, as
 * WordPress gives them through `get_allowed_block_types()`.
 *
 * Writes a draft page with the `templates/smoke-landing.php` page template, and deletes
 * it at the end. The template file does not exist: `get_page_template_slug()` reads only
 * the meta.
 *
 * Run by `AllowedBlocksTest` through `wp eval-file`. One line of output, because
 * `Site::wp()` hands back the last line of a command.
 */

$editor = static fn(?WP_Post $post): array|bool => get_allowed_block_types(
    new WP_Block_Editor_Context($post !== null ? ['post' => $post] : ['name' => 'core/edit-site']),
);

$describe = static fn(array|bool $allowed): string => match (true) {
    $allowed === true => 'all',
    $allowed === false => 'none',
    default => implode(',', $allowed),
};

$post = get_posts(['post_type' => 'post', 'name' => 'hello-world', 'numberposts' => 1])[0] ?? null;
$pageId = wp_insert_post(['post_type' => 'page', 'post_title' => 'Allowed blocks smoke', 'post_status' => 'draft']);
$page = get_post($pageId);
$pageBlocks = $editor($page instanceof WP_Post ? $page : null);

update_post_meta($pageId, '_wp_page_template', 'templates/smoke-landing.php');
$landingBlocks = $editor($page instanceof WP_Post ? $page : null);

// The `core/*` pattern of pages, expanded to the registered core blocks.
$coreOnly =
    is_array($pageBlocks)
    && in_array('core/paragraph', $pageBlocks, true)
    && in_array('core/image', $pageBlocks, true)
    && array_filter($pageBlocks, static fn(string $name): bool => !str_starts_with($name, 'core/')) === [];

printf(
    'post=%s page=%d template=%s site=%s',
    $describe($editor($post instanceof WP_Post ? $post : null)),
    (int) $coreOnly,
    $describe($landingBlocks),
    $describe($editor(null)),
);

wp_delete_post($pageId, true);
