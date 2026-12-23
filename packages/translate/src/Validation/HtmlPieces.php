<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Validation;

/**
 * Cuts a long HTML text at its line breaks and at its tags of block level, so that an engine which changes the
 * tags of the whole text can translate each run of text between them.
 */
final class HtmlPieces
{
    /**
     * A line break, or a tag of block level.
     */
    private const string BOUNDARY = '#(\R+|</?(?:p|div|ul|ol|li|h[1-6]|blockquote|table|thead|tbody|tr|td|th|br|hr|figure|figcaption)\b[^>]*>)#i';

    /**
     * The attributes of a span that only comes from a paste.
     */
    private const string PASTE_ATTRIBUTES = '#^(?:\s+data-[a-z0-9-]+(?:="[^"]*")?|\s+style="(?:\s*font-(?:size|family|weight)\s*:[^;"]*;?)*\s*")*\s*$#i';

    private const array VOID_TAGS = ['area', 'embed', 'img', 'input', 'source', 'track', 'wbr'];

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
     * A text without the `<span>` tags that a paste from a word processor or a mail client leaves: a span with
     * no other attribute than `data-*` and a `style` of font. Such a span can cut a word in two, and an engine
     * then loses a tag. A span with a class, an ID or a colour stays.
     */
    public static function withoutPasteSpans(string $text): string
    {
        $dropped = [];

        return (string) preg_replace_callback(
            '#<(/?)span\b([^>]*)>#i',
            static function (array $match) use (&$dropped): string {
                if ($match[1] !== '') {
                    return array_pop($dropped) === true ? '' : $match[0];
                }

                $drop = preg_match(self::PASTE_ATTRIBUTES, $match[2]) === 1;
                $dropped[] = $drop;

                return $drop ? '' : $match[0];
            },
            $text,
        );
    }

    /**
     * Whether an engine can translate a piece: it has a text, and its tags are balanced. Bergamot stops on a tag
     * that is not opened or not closed.
     */
    public static function isTranslatable(string $piece): bool
    {
        return trim(strip_tags(str_replace('&nbsp;', ' ', $piece))) !== '' && self::isBalanced($piece);
    }

    /**
     * Whether each tag of a text is closed, in the right order.
     */
    public static function isBalanced(string $piece): bool
    {
        $tags = [];
        preg_match_all('#<(/?)([a-z][a-z0-9-]*)\b[^>]*?(/?)>#i', $piece, $tags, PREG_SET_ORDER);
        $open = [];

        foreach ($tags as [, $closing, $name, $selfClosing]) {
            $name = strtolower($name);

            if ($selfClosing !== '' || in_array($name, self::VOID_TAGS, true)) {
                continue;
            }

            if ($closing === '') {
                $open[] = $name;

                continue;
            }

            if (array_pop($open) !== $name) {
                return false;
            }
        }

        return $open === [];
    }
}
