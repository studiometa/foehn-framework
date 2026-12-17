<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Typography;

/**
 * French typography.
 *
 * - A narrow no-break space (U+202F) goes before `;`, `!` and `?`.
 * - A no-break space (U+00A0) goes before `:`, after `«` and before `»`.
 * - The apostrophe (U+0027) after a letter or a digit becomes the typographic apostrophe (U+2019).
 *
 * A mark changes only when it ends a word: it is followed by a space, by a closing mark or by the end of
 * the text. So a URL, a time like `10:30`, an entity, a placeholder like `%s` or `{name}` stays as it is.
 * The same holds for the apostrophe, so a quote at the start of a word (`'word'`) is not changed.
 * The content of `script`, `style`, `code`, `pre`, `kbd`, `samp` and `textarea` is code: it stays as it is.
 */
final readonly class FrenchRule implements Rule
{
    private const string NARROW = "\u{202F}";

    private const string NO_BREAK = "\u{00A0}";

    private const string APOSTROPHE = "\u{2019}";

    private const string KEEP = '&#?\w+;|https?:\/\/[^\s<>"]+|mailto:\S+|%(?:\d+\$)?[-+ 0#]*\d*(?:\.\d+)?[a-zA-Z%]|\{\{.*?\}\}|%?\{[^{}\s]*\}';

    /**
     * The elements whose content is code or preformatted text, so the rule does not change it.
     */
    private const string RAW = '/(<(script|style|code|pre|kbd|samp|textarea)\b[^>]*>.*?<\/\2\s*>)/is';

    public function apply(string $text): string
    {
        // With the two groups of RAW, the parts are: text, element, tag name, text, element, tag name...
        $parts = (array) preg_split(self::RAW, $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        $result = '';

        foreach ($parts as $index => $part) {
            $result .= match ($index % 3) {
                0 => $this->text((string) $part),
                1 => (string) $part,
                default => '',
            };
        }

        return $result;
    }

    private function text(string $text): string
    {
        $text = (string) preg_replace_callback(
            '/(?<keep>'
            . self::KEEP
            . ')'
            . '|(?:(?<=[^\s\x{A0}\x{202F}!?;:.\x{2026}])|^)[ \x{A0}\x{202F}]?(?<mark>[;!?:])(?=[\s\x{A0}\x{202F})\]\x{BB}!?]|$)/u',
            static function (array $match): string {
                $mark = $match['mark'] ?? '';

                if ($mark === '') {
                    return $match[0];
                }

                return ($mark === ':' ? self::NO_BREAK : self::NARROW) . $mark;
            },
            $text,
        );

        $text = (string) preg_replace_callback(
            '/(?<keep>' . self::KEEP . ')|(?<=[\p{L}\p{N}])\x27/u',
            static fn(array $match): string => ($match['keep'] ?? '') !== '' ? $match[0] : self::APOSTROPHE,
            $text,
        );

        $text = (string) preg_replace('/«[ \x{A0}\x{202F}]*(?=\S)/u', '«' . self::NO_BREAK, $text);

        return (string) preg_replace('/(?<=\S)[ \x{A0}\x{202F}]*»/u', self::NO_BREAK . '»', $text);
    }
}
