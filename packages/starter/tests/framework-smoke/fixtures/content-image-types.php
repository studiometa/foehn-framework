<?php

declare(strict_types=1);

use Studiometa\Foehn\Images\ContentImageHooks;
use Studiometa\Foehn\Images\GlideConfig;
use Studiometa\Foehn\Images\GlideTransformer;

/**
 * Images of three types in content, with `ContentImageHooks` and the Glide driver on.
 *
 * Run by `ContentImageTypesTest` through `wp eval-file`. Prints one line of JSON: the
 * tag that `wp_filter_content_tags()` gives for each file. The attachments have no
 * file on disk: the hook reads only the attachment, and the test reads only the tag.
 */

// The starter does not turn the hook on, so this run does.
$hooks = new ContentImageHooks(new GlideTransformer(new GlideConfig()));
add_filter('wp_content_img_tag', [$hooks, 'rewrite'], 10, 3);

$base = wp_get_upload_dir()['baseurl'];
$tags = [];

foreach (['photo.jpg' => 'image/jpeg', 'loop.gif' => 'image/gif', 'logo.svg' => 'image/svg+xml'] as $name => $type) {
    $id = wp_insert_attachment([
        'post_mime_type' => $type,
        'post_title' => $name,
        'post_status' => 'inherit',
    ], 'foehn-smoke/' . $name);

    $tags[$name] = wp_filter_content_tags(sprintf(
        '<img src="%s/foehn-smoke/%s" class="wp-image-%d" alt="" />',
        $base,
        $name,
        $id,
    ));

    wp_delete_attachment($id, true);
}

echo json_encode($tags);
