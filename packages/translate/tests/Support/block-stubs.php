<?php

declare(strict_types=1);

// A block parser for the tests that have no WordPress core: the whole content is one freeform block.

if (!function_exists('parse_blocks')) {
    /**
     * @return array<int, array<string, mixed>>
     */
    function parse_blocks(string $content): array
    {
        if (trim($content) === '') {
            return [];
        }

        return [
            [
                'blockName' => null,
                'attrs' => [],
                'innerBlocks' => [],
                'innerHTML' => $content,
                'innerContent' => [$content],
            ],
        ];
    }
}

if (!function_exists('serialize_blocks')) {
    /**
     * @param array<int, array<string, mixed>> $blocks
     */
    function serialize_blocks(array $blocks): string
    {
        return implode('', array_map(static fn(array $block): string => (string) $block['innerHTML'], $blocks));
    }
}
