<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Run;

use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Content\Harvest;
use Studiometa\Foehn\Translate\Content\Outcome;

/**
 * The words of one line of the output of a run, for an item: `de: post 34 "About" (page) created as post 89.`
 */
final readonly class ItemLabel
{
    /**
     * What a line calls an item: `post 34 "About" (page)`.
     */
    public static function name(string $label, int|string $id, string $detail): string
    {
        return $label . ' ' . $id . ($detail !== '' ? ' ' . $detail : '');
    }

    /**
     * The end of a line, that names the translation: ` as post 89`, or ` in post 89` when it was updated.
     */
    public static function target(Outcome $outcome, string $label, int|string|null $id): string
    {
        if ($id === null) {
            return '';
        }

        return ($outcome === Outcome::Created ? ' as ' : ' in ') . $label . ' ' . $id;
    }

    /**
     * A text for one line of the output: on one line, and not longer than 60 characters.
     */
    public static function short(string $text): string
    {
        return mb_strimwidth(trim((string) preg_replace('/\s+/u', ' ', $text)), 0, 60, '…');
    }

    /**
     * A title and a type for a line: `"About" (page)`. A long title is cut.
     */
    public static function detail(string $title, string $type = ''): string
    {
        $title = trim((string) preg_replace(
            '/\\s+/u',
            ' ',
            html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        ));
        $quoted = $title !== '' ? '"' . mb_strimwidth($title, 0, 40, '…') . '"' : '';

        return trim($quoted . ($type !== '' ? ' (' . $type . ')' : ''));
    }

    /**
     * Say what the memory learned from an item, and what it could not learn.
     */
    public static function noteHarvest(
        Harvest $harvest,
        int $learned,
        int $unaligned,
        TargetLanguage $language,
        string $item,
        Output $output,
    ): void {
        if ($harvest->learned > $learned) {
            $output->log(sprintf(
                '%s: %s: learned %d human segment%s from the edit of a person.',
                $language->code,
                $item,
                $harvest->learned - $learned,
                ($harvest->learned - $learned) === 1 ? '' : 's',
            ));
        }

        foreach (array_slice($harvest->unaligned, $unaligned) as $field) {
            $output->log(sprintf(
                '%s: %s: nothing learned from %s, because its structure is not the one of the source.',
                $language->code,
                $item,
                $field,
            ));
        }
    }
}
