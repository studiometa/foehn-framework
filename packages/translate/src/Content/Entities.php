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
