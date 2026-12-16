<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Options;

use Studiometa\Foehn\Translate\Content\PostFields;
use Studiometa\Foehn\Translate\Content\SegmentTranslator;
use Studiometa\Foehn\Translate\Format;

/**
 * The texts of options: a string of Polylang or a translatable setting.
 *
 * A text is plain text or HTML, as the text of a post is. A number, a URL and an email address are not texts.
 */
final class Texts
{
    /**
     * Whether a value is a text that a person reads, and so a text to translate.
     */
    public static function wanted(string $text): bool
    {
        $wanted = false;

        PostFields::leaf($text, static function (string $leaf) use (&$wanted): string {
            $wanted = true;

            return $leaf;
        });

        return $wanted;
    }

    /**
     * The segments of a text, as a translation cuts it.
     *
     * @return list<array{Format, string}>
     */
    public static function segments(string $text): array
    {
        return PostFields::segmentsOf($text);
    }

    /**
     * Translate texts, with one call to the translator.
     *
     * @param list<string> $texts
     *
     * @return array<string, string> The translation of each text, by text.
     *
     * @throws \Studiometa\Foehn\Translate\Exceptions\IncompleteException When the time budget ends or the memory lacks a text and there is no translator.
     * @throws \Studiometa\Foehn\Translate\Exceptions\TranslatorException When the translator fails.
     */
    public static function translate(array $texts, SegmentTranslator $segments): array
    {
        /** @var list<array{Format, string}> $collected */
        $collected = [];
        $collect = static function (string $text, Format $format) use (&$collected): string {
            $collected[] = [$format, $text];

            return $text;
        };

        foreach ($texts as $text) {
            PostFields::leaf($text, $collect);
        }

        $found = $collected === [] ? [] : $segments->translate($collected);
        $lookup = static fn(string $text, Format $format): string => $found[$format->value][$text] ?? $text;
        $translations = [];

        foreach ($texts as $text) {
            $translations[$text] = PostFields::leaf($text, $lookup);
        }

        return $translations;
    }
}
