<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Validation;

/**
 * Checks a translation against its source.
 *
 * The placeholders (`%s`, `%d`, `%1$s`, `%%`, `{name}`) and the HTML tags of a translation must be the
 * same, as a multiset, as those of the source, except for the number of tags of emphasis. A translation that changes them breaks the page, or
 * a `sprintf()` call, so Føhn does not keep it: WordPress shows the source.
 */
final class TranslationValidator
{
    public const string PLACEHOLDER = '/%%|%(?:\d+\$)?[-+0]*(?:\'.)?\d*(?:\.\d+)?[bcdeEfFgGosuxX]|\{[A-Za-z_][A-Za-z0-9_.-]*\}/';

    private const array EMPHASIS = ['b', '/b', 'em', '/em', 'i', '/i', 'strong', '/strong', 'u', '/u'];

    private const string TAG = '/<(\/?[a-zA-Z][a-zA-Z0-9-]*)/';

    private const string CODE = '~^\s*(?:#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})|https?://\S+|(?:mailto|tel):\S+|[^\s@<>]+@[^\s@<>]+\.[a-z]{2,})\s*$~i';

    /**
     * Whether a text is a value that no language changes: a color code, a URL or an email address. An engine
     * can damage one, so it does not get it.
     */
    public static function isCode(string $text): bool
    {
        return preg_match(self::CODE, $text) === 1;
    }

    /**
     * Why a translation is not valid, or null when it is.
     */
    public function problem(string $source, string $translation): ?string
    {
        if (trim($translation) === '') {
            return 'the translation is empty';
        }

        if (self::placeholders($source) !== self::placeholders($translation)) {
            return 'the placeholders differ';
        }

        if (!self::sameTags($source, $translation)) {
            return 'the HTML tags differ';
        }

        if (self::hasWord($source) && !self::hasLetter($translation)) {
            return 'the words are lost';
        }

        return null;
    }

    public function isValid(string $source, string $translation): bool
    {
        return $this->problem($source, $translation) === null;
    }

    /**
     * Whether a text has a word, without its placeholders, tags and entities. A word has four letters or more:
     * an engine can leave out an article, like "Le %s".
     */
    private static function hasWord(string $text): bool
    {
        return preg_match('/\p{L}{4,}/u', self::prose($text)) === 1;
    }

    private static function hasLetter(string $text): bool
    {
        return preg_match('/\p{L}/u', self::prose($text)) === 1;
    }

    private static function prose(string $text): string
    {
        return (string) preg_replace([self::PLACEHOLDER, '/<[^>]*>/', '/&#?[a-zA-Z0-9]+;/'], ' ', $text);
    }

    /**
     * The same tags as a multiset. A tag of emphasis can be there more or fewer times: an engine which moves
     * words cuts one `<strong>` in two. Then each of them must still be closed, in the right order.
     */
    private static function sameTags(string $source, string $translation): bool
    {
        $expected = self::tags($source);
        $found = self::tags($translation);

        if ($expected === $found) {
            return true;
        }

        return (
            array_values(array_diff($expected, self::EMPHASIS)) === array_values(array_diff($found, self::EMPHASIS))
            && array_values(array_unique($expected)) === array_values(array_unique($found))
            && HtmlPieces::isBalanced($translation)
        );
    }

    /**
     * The placeholders of a text, sorted.
     *
     * @return list<string>
     */
    public static function placeholders(string $text): array
    {
        return self::matches(self::PLACEHOLDER, $text);
    }

    /**
     * The tag names of a text, sorted. A closing tag starts with a slash: `/a`.
     *
     * @return list<string>
     */
    public static function tags(string $text): array
    {
        return self::matches(self::TAG, $text, 1);
    }

    /**
     * @return list<string>
     */
    private static function matches(string $pattern, string $text, int $group = 0): array
    {
        $matches = [];
        preg_match_all($pattern, $text, $matches);

        $found = array_map(strtolower(...), $matches[$group]);
        sort($found);

        return $found;
    }
}
