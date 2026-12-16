<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Content;

use Closure;
use Studiometa\Foehn\Translate\Format;

/**
 * Translates the title, the excerpt and the blocks of one post.
 *
 * The title and the excerpt are text segments. The content goes through `parse_blocks()`,
 * {@see BlockSegmenter} and `serialize_blocks()`. A content with no text to translate is returned as it is.
 */
final readonly class PostContent
{
    /**
     * @param Closure(string): array<int, array<string, mixed>>|null $parse `parse_blocks()`.
     * @param Closure(array<int, array<string, mixed>>): string|null $serialize `serialize_blocks()`.
     */
    public function __construct(
        private BlockSegmenter $segmenter,
        private ?Closure $parse = null,
        private ?Closure $serialize = null,
    ) {}

    /**
     * @return array{title: string, content: string, excerpt: string}
     */
    public function translate(string $title, string $content, string $excerpt, SegmentTranslator $segments): array
    {
        $parse = $this->parse ?? self::parseBlocks(...);
        $serialize = $this->serialize ?? self::serializeBlocks(...);

        $blocks = $parse($content);
        /** @var list<array{Format, string}> $collected */
        $collected = [];
        $collect = static function (string $text, Format $format) use (&$collected): string {
            $collected[] = [$format, $text];

            return $text;
        };

        $this->segmenter->map($blocks, $collect);

        $title = Entities::decode($title);
        $excerpt = Entities::decode($excerpt);

        foreach ([$title, $excerpt] as $text) {
            if (trim($text) === '') {
                continue;
            }

            $collected[] = [Format::Text, $text];
        }

        if ($collected === []) {
            return ['title' => $title, 'content' => $content, 'excerpt' => $excerpt];
        }

        $found = $segments->translate($collected);
        $lookup = static fn(string $text, Format $format): string => $found[$format->value][$text] ?? $text;

        return [
            'title' => $lookup($title, Format::Text),
            'content' => $serialize($this->segmenter->map($blocks, $lookup)),
            'excerpt' => $lookup($excerpt, Format::Text),
        ];
    }

    /**
     * The segments of the title, the content and the excerpt, in the order of {@see self::translate()}, by field.
     *
     * @return array{title: list<array{Format, string}>, content: list<array{Format, string}>, excerpt: list<array{Format, string}>}
     */
    public function segments(string $title, string $content, string $excerpt): array
    {
        $parse = $this->parse ?? self::parseBlocks(...);
        /** @var list<array{Format, string}> $blocks */
        $blocks = [];

        $this->segmenter->map($parse($content), static function (string $text, Format $format) use (&$blocks): string {
            $blocks[] = [$format, $text];

            return $text;
        });

        $text = static fn(string $value): array => (
            trim($value) === '' ? [] : [[Format::Text, Entities::decode($value)]]
        );

        return ['title' => $text($title), 'content' => $blocks, 'excerpt' => $text($excerpt)];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function parseBlocks(string $content): array
    {
        // @mago-expect analysis:invalid-return-statement
        return parse_blocks($content);
    }

    /**
     * @param array<int, array<string, mixed>> $blocks
     */
    private static function serializeBlocks(array $blocks): string
    {
        // @mago-expect analysis:possibly-invalid-argument
        return serialize_blocks($blocks);
    }
}
