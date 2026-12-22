<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Content;

use Closure;
use Studiometa\Foehn\Translate\Format;

/**
 * Finds the texts of parsed blocks, and puts their translations back.
 *
 * It does one thing: it walks the blocks of `parse_blocks()` and calls a visitor for each text, with the
 * text and its format. The visitor gives the text that replaces it. A first walk with a visitor that keeps
 * the texts and records them lists the segments. A second walk with a visitor that gives the translations
 * returns the translated blocks. Both walks see the same texts in the same order.
 *
 * - A Føhn block: its translatable attributes are text or HTML segments (see `TranslatableAttributes`).
 * - A core block of {@see self::CORE_BLOCKS}: each chunk of `innerContent` that has text is an HTML
 *   segment, and the `alt` attribute of an image in a chunk is a text segment.
 * - A freeform block (no block name: HTML outside the block comments) is translated as a core block.
 * - Any other block is copied as it is. The inner blocks of every block are walked.
 *
 * The HTML entities of a text (other than `&amp;`, `&lt;`, `&gt;` and `&quot;`) are decoded before the visitor
 * sees it, see {@see Entities}.
 */
final readonly class BlockSegmenter
{
    /**
     * The core blocks that are translated. Their markup is simple and the engine keeps it.
     */
    public const array CORE_BLOCKS = [
        'core/paragraph',
        'core/heading',
        'core/list',
        'core/list-item',
        'core/quote',
        'core/button',
        'core/image',
    ];

    /**
     * @param Closure(string): array<string, 'text'|'html'> $attributes The translatable attributes of a block, by block name, with their format.
     */
    public function __construct(
        private Closure $attributes,
    ) {}

    /**
     * @param array<int, array<string, mixed>> $blocks The blocks, as `parse_blocks()` gives them.
     * @param Closure(string, Format): string $visit Gives the text that replaces a text.
     *
     * @return array<int, array<string, mixed>>
     */
    public function map(array $blocks, Closure $visit): array
    {
        foreach ($blocks as $index => $block) {
            $blocks[$index] = $this->block($block, $visit);
        }

        return $blocks;
    }

    /**
     * @param array<string, mixed> $block
     * @param Closure(string, Format): string $visit
     *
     * @return array<string, mixed>
     */
    private function block(array $block, Closure $visit): array
    {
        $name = $block['blockName'] ?? null;

        if (is_string($name)) {
            $block = $this->attributesOf($block, $name, $visit);
        }

        if (!is_string($name) || in_array($name, self::CORE_BLOCKS, true)) {
            $block = $this->chunks($block, $visit);
        }

        if (is_array($block['innerBlocks'] ?? null) && $block['innerBlocks'] !== []) {
            /** @var array<int, array<string, mixed>> $inner */
            $inner = $block['innerBlocks'];
            $block['innerBlocks'] = $this->map($inner, $visit);
        }

        return $block;
    }

    /**
     * @param array<string, mixed> $block
     * @param Closure(string, Format): string $visit
     *
     * @return array<string, mixed>
     */
    private function attributesOf(array $block, string $name, Closure $visit): array
    {
        $attrs = is_array($block['attrs'] ?? null) ? $block['attrs'] : [];

        foreach (($this->attributes)($name) as $attribute => $format) {
            $value = $attrs[$attribute] ?? null;

            if (!is_string($value) || trim($value) === '') {
                continue;
            }

            $attrs[$attribute] = $visit(Entities::decode($value), Format::from($format));
        }

        $block['attrs'] = $attrs;

        return $block;
    }

    /**
     * @param array<string, mixed> $block
     * @param Closure(string, Format): string $visit
     *
     * @return array<string, mixed>
     */
    private function chunks(array $block, Closure $visit): array
    {
        $content = $block['innerContent'] ?? null;

        if (!is_array($content)) {
            return $block;
        }

        foreach ($content as $index => $chunk) {
            if (!is_string($chunk)) {
                continue;
            }

            $content[$index] = $this->chunk($chunk, $visit);
        }

        $block['innerContent'] = $content;
        $block['innerHTML'] = implode('', array_filter($content, is_string(...)));

        return $block;
    }

    /**
     * The alt texts leave the chunk before the HTML segment, so the engine never sees them. Each one is
     * a text segment of its own, and its translation goes back in its place.
     *
     * @param Closure(string, Format): string $visit
     */
    private function chunk(string $chunk, Closure $visit): string
    {
        /** @var array<string, array{string, string}> $alts */
        $alts = [];
        $source = (string) preg_replace_callback(
            '/(<img\b[^>]*?\salt=")([^"]*)(")/i',
            static function (array $match) use (&$alts): string {
                $alt = html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5);

                if (trim($alt) === '') {
                    return $match[0];
                }

                $marker = "\u{E000}" . count($alts) . "\u{E000}";
                $alts[$marker] = [$alt, $match[2]];

                return $match[1] . $marker . $match[3];
            },
            $chunk,
        );

        $translated = trim(strip_tags($source)) === ''
            ? $source
            : HtmlForm::restore($source, $visit(Entities::decodeHtml($source), Format::Html));

        foreach ($alts as $marker => [$alt, $raw]) {
            $translation = $visit($alt, Format::Text);

            // An alt that does not change keeps its own escaping.
            $value = $translation === $alt
                ? $raw
                : htmlspecialchars($translation, ENT_COMPAT | ENT_HTML5 | ENT_SUBSTITUTE);

            $translated = str_replace($marker, $value, $translated);
        }

        return $translated;
    }
}
