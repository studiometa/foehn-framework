<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate;

/**
 * How a translator reads a text: plain text, or HTML (tags and block comments are kept).
 *
 * The package has its own enum so that `studiometa/foehn-bergamot` stays optional.
 */
enum Format: string
{
    case Text = 'text';
    case Html = 'html';

    /**
     * The format a source text needs: HTML when it has a tag or an entity, else plain text.
     */
    public static function of(string $text): self
    {
        return preg_match('/<\/?[a-z][^>]*>|&(?:[a-z]+|#\d+|#x[0-9a-f]+);/i', $text) === 1 ? self::Html : self::Text;
    }
}
