<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Validation;

/**
 * Cuts a long HTML text into lines and elements of block level, so that an engine which changes the tags of the
 * whole text can translate each piece.
 */
final class HtmlPieces
{
    /**
     * A line break, or the end of an element of block level.
     */
    private const string BOUNDARY = '#(\R+|(?<=</p>)|(?<=</li>)|(?<=</ul>)|(?<=</ol>)|(?<=</h[1-6]>)|(?<=</div>)|(?<=</blockquote>)|(?<=<br />)|(?<=<br>))#i';

    /**
     * The pieces of a text. Joined, they are the text.
     *
     * @return list<string>
     */
    public static function split(string $text): array
    {
        $pieces = preg_split(self::BOUNDARY, $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);

        return $pieces === false || $pieces === [] ? [$text] : $pieces;
    }

    /**
     * Whether a piece has a text to translate.
     */
    public static function hasText(string $piece): bool
    {
        return trim(strip_tags(str_replace('&nbsp;', ' ', $piece))) !== '';
    }
}
