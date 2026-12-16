<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Content;

/**
 * Gives the HTML that an engine returns the form of its source.
 *
 * An engine reads HTML and writes it again: `<br/>` comes back as `<br>`, and a chunk comes back
 * without the line breaks around it. A block that is parsed and serialized again must keep its markup
 * as it was, so the void tags and the white space around the chunk take the form of the source.
 */
final class HtmlForm
{
    private const array VOID_TAGS = [
        'area',
        'base',
        'br',
        'col',
        'embed',
        'hr',
        'img',
        'input',
        'link',
        'meta',
        'source',
        'track',
        'wbr',
    ];

    public static function restore(string $source, string $translated): string
    {
        $translated = self::whitespace($source, $translated);

        foreach (self::VOID_TAGS as $tag) {
            $endings = [];
            preg_match_all('/<' . $tag . '\b[^>]*?(\s*\/?)>/i', $source, $endings);

            if ($endings[1] === []) {
                continue;
            }

            // Each tag takes the ending of the tag at the same place in the source. When the engine
            // gives another number of tags, they all take the ending of the first one.
            $count = preg_match_all('/<' . $tag . '\b/i', $translated);
            $position = 0;
            $translated = (string) preg_replace_callback(
                '/(<' . $tag . '\b[^>]*?)\s*\/?>/i',
                static function (array $match) use ($endings, $count, &$position): string {
                    $ending = $count === count($endings[1]) ? $endings[1][$position] : $endings[1][0];
                    $position++;

                    return $match[1] . $ending . '>';
                },
                $translated,
            );
        }

        return $translated;
    }

    /**
     * The white space before and after the text is the one of the source.
     */
    private static function whitespace(string $source, string $translated): string
    {
        $before = [];
        $after = [];
        preg_match('/^\s*/', $source, $before);
        preg_match('/\s*$/', $source, $after);

        return $before[0] . trim($translated) . $after[0];
    }
}
