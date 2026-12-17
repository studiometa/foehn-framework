<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Validation;

/**
 * Hides the placeholders of a text from the translator, and puts them back.
 *
 * Two ways to hide them:
 *
 * - A marker like `[[1]]` takes the place of each placeholder. The engine keeps such a marker.
 * - A sample number takes the place of the only placeholder of a form of a plural string. The engine then
 *   translates a real phrase, like "2 minutes read", and the plural form agrees with the singular form.
 *
 * A translation that lost a marker or a number, or that has one twice, does not come back: the result is null.
 */
final class Placeholders
{
    private const string MARKER = '/\[\[\s*(\d+)\s*\]\]/';

    /**
     * The text with a marker for each placeholder, and the placeholders by marker number. Null when the text
     * has no placeholder, or when it already has a marker.
     *
     * @return array{string, array<int, string>}|null
     */
    public static function protect(string $text): ?array
    {
        if (str_contains($text, '[[')) {
            return null;
        }

        /** @var array<int, string> $map */
        $map = [];
        $protected = (string) preg_replace_callback(
            TranslationValidator::PLACEHOLDER,
            static function (array $match) use (&$map): string {
                $number = count($map) + 1;
                $map[$number] = $match[0];

                return '[[' . $number . ']]';
            },
            $text,
        );

        return $map === [] ? null : [$protected, $map];
    }

    /**
     * The translation with its placeholders back. Null when a marker is missing, is twice there, or is unknown.
     *
     * @param array<int, string> $map
     */
    public static function restore(string $translation, array $map): ?string
    {
        $found = [];
        preg_match_all(self::MARKER, $translation, $found);
        $numbers = array_map(intval(...), $found[1]);
        sort($numbers);

        if ($numbers !== range(1, count($map))) {
            return null;
        }

        return (string) preg_replace_callback(
            self::MARKER,
            static fn(array $match): string => $map[(int) $match[1]],
            $translation,
        );
    }

    /**
     * The text with a number in place of its only placeholder, and that placeholder. Null when the text does not
     * have exactly one placeholder (`%%` is not one), or already has the number.
     *
     * @return array{string, string}|null
     */
    public static function sample(string $text, int $number): ?array
    {
        $found = [];
        preg_match_all(TranslationValidator::PLACEHOLDER, $text, $found);
        $placeholders = array_values(array_filter($found[0], static fn(string $value): bool => $value !== '%%'));

        if (count($placeholders) !== 1 || self::count($text, $number) > 0) {
            return null;
        }

        $placeholder = $placeholders[0];
        $position = (int) strpos($text, $placeholder);

        return [substr_replace($text, (string) $number, $position, strlen($placeholder)), $placeholder];
    }

    /**
     * The translation of a sampled text, with the placeholder in place of the number. Null unless the number is
     * there exactly once.
     */
    public static function unsample(string $translation, string $placeholder, int $number): ?string
    {
        if (self::count($translation, $number) !== 1) {
            return null;
        }

        return (string) preg_replace_callback(self::number($number), static fn(): string => $placeholder, $translation);
    }

    private static function count(string $text, int $number): int
    {
        return (int) preg_match_all(self::number($number), $text);
    }

    private static function number(int $number): string
    {
        return '/(?<![\d])' . $number . '(?![\d])/';
    }
}
