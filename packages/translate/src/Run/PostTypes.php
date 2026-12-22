<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Run;

use InvalidArgumentException;
use Studiometa\Foehn\Contracts\Multilingual;

/**
 * The post types that a run can translate.
 */
final class PostTypes
{
    /**
     * Post types that are not content. The media are out of scope: a run does not translate attachments.
     */
    private const array IGNORED = ['attachment', 'revision', 'nav_menu_item'];

    /**
     * Whether a run never translates the post type.
     */
    public static function ignored(string $type): bool
    {
        return in_array($type, self::IGNORED, true);
    }

    /**
     * @throws InvalidArgumentException When a run cannot translate the post type.
     */
    public static function assertTranslatable(string $type, Multilingual $multilingual): void
    {
        if (self::ignored($type)) {
            throw new InvalidArgumentException(sprintf(
                'The post type "%s" is not content: a run does not translate media, revisions or menu items.',
                $type,
            ));
        }

        if (!$multilingual->isTranslatedPostType($type)) {
            throw new InvalidArgumentException(sprintf(
                'The post type "%s" is not translated by the multilingual plugin.',
                $type,
            ));
        }
    }
}
