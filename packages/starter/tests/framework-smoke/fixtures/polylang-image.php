<?php

declare(strict_types=1);

/**
 * An image in the content of the French post of `PolylangTest`, through `wp eval-file`.
 *
 * - `setup`: writes a JPEG to the uploads, adds it to the library, and puts it in the
 *   content of `bonjour`. Run after the `setup` of `polylang.php`.
 * - `teardown`: removes the attachment, its file, and the content of `bonjour`.
 *
 * Prints one line, because `Site::wp()` hands back the last line.
 */

/** @var list<string> $args */
$french = get_page_by_path('bonjour', OBJECT, 'post');
$file = 'foehn-smoke-language/photo.jpg';

switch ($args[0] ?? '') {
    case 'setup':
        $path = wp_get_upload_dir()['basedir'] . '/' . $file;
        wp_mkdir_p(dirname($path));
        $image = imagecreatetruecolor(1200, 800);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 80, 40));
        imagejpeg($image, $path);

        $id = wp_insert_attachment([
            'post_mime_type' => 'image/jpeg',
            'post_title' => 'Photo',
            'post_status' => 'inherit',
        ], $file);
        wp_update_attachment_metadata($id, ['width' => 1200, 'height' => 800, 'file' => $file]);

        wp_update_post([
            'ID' => $french->ID,
            'post_content' => sprintf('<img src="%s" class="wp-image-%d" alt="" />', wp_get_attachment_url($id), $id),
        ]);

        echo $id;
        break;

    case 'teardown':
        foreach (get_posts([
            'post_type' => 'attachment',
            'post_status' => 'any',
            'numberposts' => -1,
            'meta_key' => '_wp_attached_file',
            'meta_value' => $file,
            'lang' => '',
        ]) as $attachment) {
            wp_delete_attachment($attachment->ID, true);
        }

        if ($french !== null) {
            wp_update_post(['ID' => $french->ID, 'post_content' => '']);
        }

        echo 'done';
        break;
}
