<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Validation;

/**
 * Checks a translation against its source.
 *
 * The placeholders (`%s`, `%d`, `%1$s`, `%%`, `{name}`) and the HTML tags of a translation must be the
 * same, as a multiset, as those of the source. A translation that changes them breaks the page, or
 * a `sprintf()` call, so Føhn does not keep it: WordPress shows the source.
 */
final class TranslationValidator
{
    private const string PLACEHOLDER = '/%%|%(?:\d+\$)?[-+0]*(?:\'.)?\d*(?:\.\d+)?[bcdeEfFgGosuxX]|\{[A-Za-z_][A-Za-z0-9_.-]*\}/';

    private const string TAG = '/<(\/?[a-zA-Z][a-zA-Z0-9-]*)/';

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

        if (self::tags($source) !== self::tags($translation)) {
            return 'the HTML tags differ';
        }

        return null;
    }

    public function isValid(string $source, string $translation): bool
    {
        return $this->problem($source, $translation) === null;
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
