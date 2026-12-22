<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Content;

use WP_Post;

/**
 * The titles of the posts that have a title to translate. The filter `foehn/translate/title` returns false for a
 * source whose title is a name or the original title of a work.
 */
final class PostTitle
{
    /**
     * The text to translate: the title of a post or of its translation, or an empty string when the title of the
     * source is kept.
     */
    public static function text(WP_Post $source, WP_Post $post): string
    {
        return self::isKept($source) ? '' : $post->post_title;
    }

    /**
     * The title of the translation: the translated text, or the title of the source when it is kept.
     */
    public static function of(WP_Post $source, string $translated): string
    {
        return self::isKept($source) ? $source->post_title : $translated;
    }

    private static function isKept(WP_Post $source): bool
    {
        return apply_filters('foehn/translate/title', true, $source) === false;
    }
}
