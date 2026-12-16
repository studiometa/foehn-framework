<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Content;

use WP_Post;

/**
 * The slug of the translation of a post.
 *
 * The slug is the translated title, as WordPress writes a slug. WordPress does not check a draft for a slug that is
 * taken, so Føhn asks as for a published post. Polylang gives one slug to one post per post type, so the slug of a
 * post in another language is taken: the new slug then ends with the code of the language, and WordPress adds a
 * number when that is taken too. A translation that has a slug keeps it, because a person can have changed it.
 */
final class PostSlug
{
    /**
     * The slug to write, or null when the translation has one.
     *
     * @param WP_Post|null $current The translation, when it exists.
     */
    public static function for(?WP_Post $current, string $title, string $type, string $code, int $parent): ?string
    {
        if ($current !== null && $current->post_name !== '') {
            return null;
        }

        $id = $current->ID ?? 0;
        $slug = sanitize_title($title);

        if ($slug === '' || wp_unique_post_slug($slug, $id, 'publish', $type, $parent) === $slug) {
            return $slug;
        }

        return wp_unique_post_slug($slug . '-' . $code, $id, 'publish', $type, $parent);
    }
}
