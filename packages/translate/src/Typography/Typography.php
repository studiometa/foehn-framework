<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Typography;

/**
 * Applies the typography of a language to a translation.
 *
 * It splits an HTML text in tags and text. The rule of the language sees the text only: never a tag, an
 * attribute, a comment, or the content of `script`, `style`, `code` and `pre`. A language that has no rule
 * keeps its text as it is. To add a language, write a {@see Rule} and add it to the `match` of {@see self::for()}.
 */
final readonly class Typography
{
    private const string TOKENS = '/(<!--.*?-->|<\/?[a-zA-Z](?:"[^"]*"|\'[^\']*\'|[^>"\'])*+>)/s';

    private const string RAW_TAGS = '/^<(script|style|code|pre|kbd|samp|textarea)\b/i';

    public function __construct(
        private ?Rule $rule = null,
    ) {}

    /**
     * @param string $language A language code or a locale: `fr`, `fr_FR`, `fr-CA`.
     */
    public static function for(string $language): self
    {
        return new self(match (strtolower(explode('_', str_replace('-', '_', $language))[0])) {
            'fr' => new FrenchRule(),
            default => null,
        });
    }

    public function apply(string $text): string
    {
        if ($this->rule === null) {
            return $text;
        }

        $parts = (array) preg_split(self::TOKENS, $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        $raw = null;

        foreach ($parts as $index => $part) {
            $part = (string) $part;

            if (($index % 2) === 0) {
                $parts[$index] = $raw === null ? $this->rule->apply($part) : $part;

                continue;
            }

            if ($raw !== null) {
                $raw = preg_match('/^<\/' . $raw . '\s*>$/i', $part) === 1 ? null : $raw;

                continue;
            }

            $raw = preg_match(self::RAW_TAGS, $part, $tag) === 1 && !str_ends_with($part, '/>')
                ? strtolower($tag[1])
                : null;
        }

        return implode('', array_map(strval(...), $parts));
    }
}
