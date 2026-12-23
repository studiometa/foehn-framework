<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Content;

use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Contracts\Translator;
use Studiometa\Foehn\Translate\Exceptions\IncompleteException;
use Studiometa\Foehn\Translate\Exceptions\TranslatorException;
use Studiometa\Foehn\Translate\Format;
use Studiometa\Foehn\Translate\Memory\KeptInSource;
use Studiometa\Foehn\Translate\Memory\TranslationMemory;
use Studiometa\Foehn\Translate\Run\Budget;
use Studiometa\Foehn\Translate\Validation\GuardedTranslation;
use Studiometa\Foehn\Translate\Validation\TranslationValidator;

/**
 * Translates the segments of a post into one language: the memory first, then the translator, in batches.
 *
 * The memory entries of a person ({@see \Studiometa\Foehn\Translate\Memory\TranslationMemory::HUMAN}) are used as any entry,
 * and they win over the translator.
 *
 * A translation that fails the checks (the placeholders and the tags of its source) gets a second try with
 * markers in place of the placeholders ({@see GuardedTranslation}). When it fails again, it is not kept: its
 * segment stays in the source language, and {@see self::$rejected} counts it and {@see self::$keptInSource} lists it. When the time budget ends
 * or the memory does not have a segment and there is no translator, the post is incomplete.
 */
final class SegmentTranslator
{
    /**
     * The segments that were rejected, over all the calls.
     */
    public int $rejected = 0;

    /**
     * The segments that were rejected, with the translation of the engine and the reason, over all the calls.
     *
     * @var list<array{source: string, translation: string, reason: string}>
     */
    public array $keptInSource = [];

    /**
     * What a person wrote, to teach the memory ({@see Harvest}).
     */
    public readonly Harvest $harvest;

    public function __construct(
        private readonly TranslationMemory $memory,
        private readonly ?Translator $translator,
        private readonly TargetLanguage $language,
        private readonly Budget $budget,
        private readonly TranslationValidator $validator = new TranslationValidator(),
        private readonly int $batchSize = 50,
        private readonly ?KeptInSource $kept = null,
    ) {
        $this->harvest = new Harvest($memory, $language->from(), $language->to());
    }

    /**
     * @param list<array{Format, string}> $segments
     *
     * @return array<string, array<string, string>> The translation of each text, by format value.
     *
     * @throws IncompleteException When a segment has no translation and cannot get one in this run.
     * @throws TranslatorException When the translator fails.
     */
    public function translate(array $segments): array
    {
        $needed = [Format::Text->value => [], Format::Html->value => []];

        foreach ($segments as [$format, $text]) {
            $needed[$format->value][$text] = true;
        }

        $from = $this->language->from();
        $to = $this->language->to();
        /** @var array<string, array<string, string>> $found */
        $found = [];

        foreach ($needed as $format => $set) {
            $texts = array_map(strval(...), array_keys($set));
            // A color code or a URL is the same in every language: not the memory, not the engine.
            $codes = array_values(array_filter($texts, TranslationValidator::isCode(...)));
            $texts = array_values(array_diff($texts, $codes));
            $found[$format] = $this->memory->getMany($from, $to, Format::from($format), $texts);
            $missing = array_values(array_filter(
                $texts,
                static fn(string $text): bool => !array_key_exists($text, $found[$format]),
            ));

            $found[$format] += array_combine($codes, $codes);

            if ($missing === []) {
                continue;
            }

            if ($this->translator === null) {
                throw new IncompleteException(
                    'The translation memory does not have all the texts, and there is no translator.',
                );
            }

            foreach (array_chunk($missing, max(1, $this->batchSize)) as $batch) {
                if ($this->budget->expired()) {
                    throw new IncompleteException('The time budget ended.');
                }

                $found[$format] += $this->batch($this->translator, $batch, Format::from($format), $from, $to);
            }
        }

        // The variable carries the type of the result for the analyser.
        // @mago-expect lint:inline-variable-return
        /** @var array<string, array<string, string>> $filtered */
        $filtered = array_map(static fn(array $texts): array => array_map(
            static fn(string $text): string => (string) apply_filters('foehn/translate/text', $text, $to),
            $texts,
        ), $found);

        return $filtered;
    }

    /**
     * @param list<string> $batch
     *
     * @return array<string, string> The valid translations, by source text.
     */
    private function batch(Translator $translator, array $batch, Format $format, string $from, string $to): array
    {
        $result = new GuardedTranslation($translator, $this->validator, true)->translate($batch, $from, $to, $format);
        $valid = $result['valid'];
        $this->rejected += count($result['rejected']);
        $this->keptInSource = [...$this->keptInSource, ...$result['rejected']];
        $this->kept?->record($from, $to, $format, $result['rejected']);

        $this->memory->putMany($from, $to, $format, $valid, $translator->name(), $translator->version());

        return $valid;
    }
}
