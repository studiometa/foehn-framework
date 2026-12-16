<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Bergamot;

use InvalidArgumentException;

/**
 * The records that the engine reads and writes.
 *
 * Input: for each text, a kind byte (`T` or `H`), the text and a NUL byte. Output: for each text,
 * the translation and a NUL byte, in the same order.
 */
final class Records
{
    /**
     * @param list<string> $texts
     * @param list<Format> $formats One format for each text.
     */
    public static function encode(array $texts, array $formats): string
    {
        if (count($texts) !== count($formats)) {
            throw new InvalidArgumentException('Give one format for each text.');
        }

        $input = '';

        foreach ($texts as $index => $text) {
            if (str_contains($text, "\0")) {
                throw new InvalidArgumentException(sprintf('The text %d contains a NUL byte.', $index));
            }

            $input .= $formats[$index]->value . $text . "\0";
        }

        return $input;
    }

    /**
     * @return list<string>
     *
     * @throws TranslationException When the output does not hold one record for each text.
     */
    public static function decode(string $output, int $expected): array
    {
        if ($output !== '' && !str_ends_with($output, "\0")) {
            throw new TranslationException('The output of the engine is cut: its last record has no end.');
        }

        $records = $output === '' ? [] : explode("\0", substr($output, 0, -1));

        if (count($records) !== $expected) {
            throw new TranslationException(sprintf(
                'The engine gave %d translations for %d texts.',
                count($records),
                $expected,
            ));
        }

        return $records;
    }
}
