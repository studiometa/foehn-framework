<?php

declare(strict_types=1);

/**
 * What WordPress holds for the style and the variation of `SmokeBlockLooks`.
 *
 * The styles are read from the registry that `register_block_style()` writes. The
 * variation is read as the editor gets it: from the block settings that WordPress
 * gives to the editor, which read the variations of the block type through the
 * `get_block_type_variations` filter.
 *
 * Run by `BlockStylesAndVariationsTest` through `wp eval-file`. One line of JSON,
 * because `Site::wp()` hands back the last line of a command.
 */

$styles = WP_Block_Styles_Registry::get_instance();
$settings = get_block_editor_server_block_settings();
$variations = array_column($settings['core/group']['variations'] ?? [], null, 'name');

echo wp_json_encode([
    'image' => $styles->get_registered('core/image', 'smoke-framed'),
    'gallery' => $styles->is_registered('core/gallery', 'smoke-framed'),
    'variation' => $variations['smoke-card'] ?? null,
]);
