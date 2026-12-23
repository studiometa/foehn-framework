<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Content;

/**
 * Turns the HTML entities of a text into the characters that they stand for.
 *
 * An engine does not read `visitor&#8217;s` as a word: it reads `#8217;s` as text. So the engine gets
 * `visitor’s`. The four entities that HTML needs stay as they are: `&amp;`, `&lt;`, `&gt;` and `&quot;`.
 * A text that has no other entity is not changed.
 */
final class Entities
{
    private const array KEPT = ['&', '<', '>', '"'];

    /**
     * Decodes the entities of the text nodes of an HTML fragment. A tag and its attributes stay as they are.
     */
    public static function decodeHtml(string $html): string
    {
        if (!str_contains($html, '&')) {
            return $html;
        }

        $parts = preg_split('/(<(?:[^>"\']|"[^"]*"|\'[^\']*\')*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE);

        if ($parts === false) {
            return self::decode($html);
        }

        foreach ($parts as $index => $part) {
            // The odd parts are the tags that the split captured.
            if (($index % 2) !== 0) {
                continue;
            }

            $parts[$index] = self::decode($part);
        }

        return implode('', $parts);
    }

    public static function decode(string $text): string
    {
        if (!str_contains($text, '&')) {
            return $text;
        }

        return (string) preg_replace_callback(
            '/&(?:#\d+|#[xX][0-9a-fA-F]+|[a-zA-Z][a-zA-Z0-9]*);/',
            static function (array $match): string {
                $character = html_entity_decode($match[0], ENT_QUOTES | ENT_HTML5, 'UTF-8');

                return $character === $match[0] || in_array($character, self::KEPT, true) ? $match[0] : $character;
            },
            $text,
        );
    }
}
