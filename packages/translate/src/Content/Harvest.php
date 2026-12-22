<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Content;

use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Config\TranslationConfig;
use Studiometa\Foehn\Translate\Format;
use Studiometa\Foehn\Translate\Memory\TranslationMemory;

/**
 * Teaches the translation memory what a person wrote.
 *
 * A person fixes a translation of Føhn by hand. The source and the fixed translation are cut in segments with
 * the segmenters of the translation. The segments are paired only when the structures are the same: the same
 * number of segments, with the same formats, in the same order. Otherwise nothing is learned from the field,
 * and {@see self::$unaligned} says so.
 *
 * The source may have changed since Føhn translated it. Then a segment of the source now is not always the
 * segment that was translated at the same place. Føhn stores the memory keys of the segments that it translated
 * ({@see self::keys()}). With them, the structure of the translation is checked against what Føhn wrote, and a
 * segment of the translation is paired with the segment of the source that has its key: a segment of the source
 * that changed is not paired, and a segment that moved is. Each pair whose translation is not the one of the memory is stored as a
 * human entry ({@see TranslationMemory::HUMAN}), which wins over any machine entry. So the same text is never
 * translated wrong again, and a segment of a post that did not change keeps its human translation.
 *
 * A pair whose translation is the source text, with no entry in the memory, is not learned: it is a text that
 * the checks of the translation rejected, not a choice of a person.
 */
final class Harvest
{
    /**
     * The number of human entries stored, over all the calls.
     */
    public int $learned = 0;

    /**
     * The labels of the fields that were not learned because their structures differ, over all the calls.
     *
     * @var list<string>
     */
    public array $unaligned = [];

    public function __construct(
        private readonly TranslationMemory $memory,
        private readonly string $from,
        private readonly string $to,
    ) {}

    public static function for(TranslationConfig $config, TargetLanguage $language): self
    {
        return new self(new TranslationMemory($config->memoryDirectory()), $language->from(), $language->to());
    }

    /**
     * The harvest of a language by its code, or null when TranslationConfig has not this language.
     */
    public static function forLanguage(TranslationConfig $config, ?string $code): ?self
    {
        return $code !== null && array_key_exists($code, $config->languages)
            ? self::for($config, $config->target($code))
            : null;
    }

    /**
     * The memory keys of the segments, in order. Føhn stores them when it translates, to pair the segments of an edit.
     *
     * @param list<array{Format, string}> $segments
     *
     * @return list<string>
     */
    public static function keys(array $segments): array
    {
        return array_map(static fn(array $segment): string => TranslationMemory::key(
            $segment[0],
            $segment[1],
        ), $segments);
    }

    /**
     * Learn the pairs of one field.
     *
     * @param string $label The name of the field, for the output.
     * @param list<array{Format, string}> $source The segments of the source, as they are now.
     * @param list<array{Format, string}> $translation The segments of the translation, as they are now.
     * @param bool $approved Whether a person approved the translation as it is. Then the segments that are the
     *        text of the machine become human entries too.
     * @param list<string>|null $keys The keys of the segments that Føhn translated ({@see self::keys()}), when it
     *        stored them. With no keys, the segments of the translation are paired with the segments of the source
     *        by position, so the source must not have changed.
     *
     * @return int The number of entries stored.
     */
    public function learn(
        string $label,
        array $source,
        array $translation,
        bool $approved = false,
        ?array $keys = null,
    ): int {
        $triples = $keys === null
            ? $this->byPosition($source, $translation)
            : $this->byKey($source, $translation, $keys);

        if ($triples === null) {
            $this->unaligned[] = $label;

            return 0;
        }

        /** @var array<string, array<string, string>> $pairs */
        $pairs = [Format::Text->value => [], Format::Html->value => []];

        foreach ($triples as [$format, $text, $translated]) {
            $written = $format === Format::Html ? trim($translated) : $translated;

            if ($written !== '') {
                $pairs[$format->value][$text] = $written;
            }
        }

        $stored = 0;

        foreach ($pairs as $value => $texts) {
            $format = Format::from($value);
            $entries = $this->memory->getEntries(
                $this->from,
                $this->to,
                $format,
                array_map(strval(...), array_keys($texts)),
            );
            $changed = [];

            foreach ($texts as $text => $written) {
                // An array key that looks like a number is an int.
                // @mago-expect analysis:redundant-cast
                $text = (string) $text;

                if ($this->wanted($format, $text, $written, $entries[$text] ?? null, $approved)) {
                    $changed[$text] = $written;
                }
            }

            $this->memory->putMany($this->from, $this->to, $format, $changed, TranslationMemory::HUMAN, '');
            $stored += count($changed);
        }

        $this->learned += $stored;

        return $stored;
    }

    /**
     * @param list<array{Format, string}> $source
     * @param list<array{Format, string}> $translation
     *
     * @return list<array{Format, string, string}>|null Null when the structures differ.
     */
    private function byPosition(array $source, array $translation): ?array
    {
        if (count($source) !== count($translation)) {
            return null;
        }

        $triples = [];

        foreach ($source as $index => [$format, $text]) {
            if ($translation[$index][0] !== $format) {
                return null;
            }

            $triples[] = [$format, $text, $translation[$index][1]];
        }

        return $triples;
    }

    /**
     * @param list<array{Format, string}> $source
     * @param list<array{Format, string}> $translation
     * @param list<string> $keys
     *
     * @return list<array{Format, string, string}>|null Null when the translation is not as Føhn wrote it.
     */
    private function byKey(array $source, array $translation, array $keys): ?array
    {
        if (count($keys) !== count($translation)) {
            return null;
        }

        $current = array_combine(self::keys($source), $source);
        $triples = [];

        foreach ($keys as $index => $key) {
            $segment = $current[$key] ?? null;

            // A segment of the source that changed since has no pair: its translation is the one of the old text.
            if ($segment === null) {
                continue;
            }

            if ($translation[$index][0] !== $segment[0]) {
                return null;
            }

            $triples[] = [$segment[0], $segment[1], $translation[$index][1]];
        }

        return $triples;
    }

    /**
     * @param array{string, string}|null $entry
     */
    private function wanted(Format $format, string $source, string $written, ?array $entry, bool $approved): bool
    {
        if ($entry === null) {
            return $written !== trim($source);
        }

        $machine = $entry[1] !== TranslationMemory::HUMAN;
        $same = $this->same($format, $source, $entry[0], $written);

        return !$same || $machine && $approved;
    }

    private function same(Format $format, string $source, string $remembered, string $written): bool
    {
        if ($format === Format::Text) {
            return $this->filtered($remembered) === $written;
        }

        return trim($this->filtered(HtmlForm::restore($source, $remembered))) === $written;
    }

    /**
     * The text as the `foehn/translate/text` filter gives it, as a run writes it.
     */
    private function filtered(string $text): string
    {
        return (string) apply_filters('foehn/translate/text', $text, $this->to);
    }
}
