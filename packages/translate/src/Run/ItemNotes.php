<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Run;

use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Content\MenuTranslator;
use Studiometa\Foehn\Translate\Content\Outcome;
use Studiometa\Foehn\Translate\Content\SegmentTranslator;

/**
 * What a run tells a person about an item, beyond the line of its outcome: the texts that stay in the source
 * language, and the items of a menu that are left out.
 */
final readonly class ItemNotes
{
    /**
     * The most texts that a run names, in each language, as kept in the source language.
     */
    private const int KEPT_LINES = 10;

    /**
     * Name the segments that the checks rejected in a run, and that stay in the source language.
     */
    public static function kept(SegmentTranslator $segments, TargetLanguage $language, Output $output): void
    {
        if ($segments->rejected === 0) {
            return;
        }

        $output->warning(sprintf(
            '%s: %d text%s kept in the source language: the translation changed its placeholders or its tags.',
            $language->code,
            $segments->rejected,
            $segments->rejected === 1 ? '' : 's',
        ));

        foreach (array_slice($segments->keptInSource, 0, self::KEPT_LINES) as $text) {
            $output->log(sprintf(
                '%s: kept in the source language: "%s" (%s).',
                $language->code,
                ItemLabel::short($text['source']),
                $text['reason'],
            ));
        }

        if (count($segments->keptInSource) > self::KEPT_LINES) {
            $output->log(sprintf(
                '%s: and %d more. "wp foehn-translate status" lists them all.',
                $language->code,
                count($segments->keptInSource) - self::KEPT_LINES,
            ));
        }
    }

    /**
     * Translate the menu of a location, and warn about the items that it leaves out.
     *
     * A person may publish the translation of a target, and the item comes in with the next run.
     */
    public static function menu(
        MenuTranslator $translator,
        string $location,
        TargetLanguage $language,
        SegmentTranslator $segments,
        Output $output,
    ): Outcome {
        $outcome = $translator->translate($location, $language, $segments);

        foreach ($outcome === Outcome::UpToDate ? [] : $translator->leftOut($location, $language->code) as $item) {
            $output->warning(sprintf(
                '%s: menu %s: the item %s is left out, because its target has no published translation.',
                $language->code,
                $location,
                ItemLabel::detail($item->title !== '' ? $item->title : get_the_title($item->objectId)),
            ));
        }

        if ($outcome === Outcome::Skipped) {
            $output->warning(sprintf(
                '%s: menu %s: no item has a published translation, so no menu was written.',
                $language->code,
                $location,
            ));
        }

        return $outcome;
    }
}
