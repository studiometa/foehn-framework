<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Validation;

use Studiometa\Foehn\Translate\Content\Entities;
use Studiometa\Foehn\Translate\Content\HtmlForm;
use Studiometa\Foehn\Translate\Contracts\Translator;
use Studiometa\Foehn\Translate\Exceptions\TranslatorException;
use Studiometa\Foehn\Translate\Format;

/**
 * Translates a batch of texts and keeps only the translations that are valid.
 *
 * The first try gives the texts to the translator as they are, with a sample number for the placeholder
 * ({@see Placeholders::sample()}), or with a marker in place of each placeholder ({@see Placeholders::protect()}) when
 * `$protectFirst` is on. A translation that fails the checks of {@see TranslationValidator} gets a second
 * try, with a marker in place of each placeholder. A text that fails twice is rejected, with the reason of the
 * second try. A text that had its markers from the first try does not get a second try: it would be the same.
 */
final readonly class GuardedTranslation
{
    /**
     * @param bool $protectFirst Give the texts to the translator with a marker in place of each placeholder
     *                           from the first try, so that the translator never sees a `{name}` or a `%s`.
     */
    public function __construct(
        private Translator $translator,
        private TranslationValidator $validator = new TranslationValidator(),
        private bool $protectFirst = false,
    ) {}

    /**
     * @param list<string> $batch
     * @param array<string, int> $samples The sample number to use for a text, by text.
     *
     * @return array{valid: array<string, string>, rejected: list<array{source: string, translation: string, reason: string}>, recovered: int}
     *
     * @throws TranslatorException When the translator fails.
     */
    public function translate(array $batch, string $from, string $to, Format $format, array $samples = []): array
    {
        $prepared = [];
        $placeholders = [];
        $markers = [];

        foreach ($batch as $source) {
            $sample = array_key_exists($source, $samples) ? Placeholders::sample($source, $samples[$source]) : null;
            $protected = $this->protectFirst && $sample === null ? Placeholders::protect($source) : null;
            $prepared[] = $sample[0] ?? $protected[0] ?? $source;
            $placeholders[$source] = $sample[1] ?? null;
            $markers[$source] = $protected[1] ?? null;
        }

        $translations = $this->call($prepared, $from, $to, $format);
        $valid = [];
        $failed = [];

        foreach ($batch as $position => $source) {
            [$translation, $lost] = $this->undo(
                $translations[$position],
                $placeholders[$source],
                $markers[$source],
                $samples[$source] ?? 0,
            );
            $problem = $translation === null ? $lost : $this->validator->problem($source, $translation);

            if ($translation !== null && $problem === null) {
                $valid[$source] = $translation;

                continue;
            }

            $failed[$source] = [$translation ?? $translations[$position], $problem, $markers[$source] !== null];
        }

        $result = $this->second($failed, $valid, $from, $to, $format);

        return $format === Format::Html ? $this->pieces($result, $from, $to) : $result;
    }

    /**
     * Put the placeholders back in a translation. Null when the translator lost one of them.
     *
     * @param array<int, string>|null $markers
     *
     * @return array{string|null, string} The translation, and why it is lost when it is null.
     */
    private function undo(string $translation, ?string $placeholder, ?array $markers, int $number): array
    {
        if ($placeholder !== null) {
            return [Placeholders::unsample($translation, $placeholder, $number), 'the number of the sample is lost'];
        }

        if ($markers !== null) {
            return [Placeholders::restore($translation, $markers), 'a placeholder is lost'];
        }

        return [$translation, ''];
    }

    /**
     * The second try, with markers, for the texts that failed the first one.
     *
     * @param array<array-key, array{string, string|null, bool}> $failed The translation, the problem and whether the
     *        text had its markers already, by source text.
     * @param array<string, string> $valid
     *
     * @return array{valid: array<string, string>, rejected: list<array{source: string, translation: string, reason: string}>, recovered: int}
     */
    private function second(array $failed, array $valid, string $from, string $to, Format $format): array
    {
        $recovered = 0;
        $rejected = [];
        $retry = [];

        foreach ($failed as $source => [$translation, $problem, $again]) {
            $source = (string) $source;
            $protected = $again ? null : Placeholders::protect($source);

            if ($protected === null) {
                $rejected[] = ['source' => $source, 'translation' => $translation, 'reason' => (string) $problem];

                continue;
            }

            $retry[$source] = $protected;
        }

        if ($retry !== []) {
            $sources = array_map(strval(...), array_keys($retry));
            $second = $this->call(array_column($retry, 0), $from, $to, $format);

            foreach ($sources as $position => $source) {
                $translation = Placeholders::restore($second[$position], $retry[$source][1]);
                $problem = $translation === null
                    ? 'a placeholder is lost'
                    : $this->validator->problem($source, $translation);

                if ($translation !== null && $problem === null) {
                    $valid[$source] = $translation;
                    $recovered++;

                    continue;
                }

                $rejected[] = [
                    'source' => $source,
                    'translation' => $translation ?? $second[$position],
                    'reason' => (string) $problem,
                ];
            }
        }

        return ['valid' => $valid, 'rejected' => $rejected, 'recovered' => $recovered];
    }

    /**
     * The last try for HTML: the rejected texts, piece by piece. A piece that fails too stays in the source
     * language, and is rejected alone. A text with no valid piece is rejected as a whole.
     *
     * @param array{valid: array<string, string>, rejected: list<array{source: string, translation: string, reason: string}>, recovered: int} $result
     *
     * @return array{valid: array<string, string>, rejected: list<array{source: string, translation: string, reason: string}>, recovered: int}
     */
    private function pieces(array $result, string $from, string $to): array
    {
        $rejected = [];

        foreach ($result['rejected'] as $failure) {
            $clean = HtmlPieces::withoutPasteSpans($failure['source']);

            if ($clean !== $failure['source']) {
                $whole = $this->translate([$clean], $from, $to, Format::Html);

                if (array_key_exists($clean, $whole['valid'])) {
                    $result['valid'][$failure['source']] = $whole['valid'][$clean];
                    $result['recovered']++;
                    $rejected = [...$rejected, ...$whole['rejected']];

                    continue;
                }
            }

            $pieces = HtmlPieces::split($failure['source']);
            $texts = array_values(array_unique(array_filter($pieces, HtmlPieces::isTranslatable(...))));

            // A text of one piece would fail again.
            if (count($pieces) < 2 || $texts === []) {
                $rejected[] = $failure;

                continue;
            }

            $part = $this->translate($texts, $from, $to, Format::Html);

            if ($part['valid'] === []) {
                $rejected[] = $failure;

                continue;
            }

            $result['valid'][$failure['source']] = implode('', array_map(
                static fn(string $piece): string => array_key_exists($piece, $part['valid'])
                    ? HtmlForm::restore($piece, $part['valid'][$piece])
                    : $piece,
                $pieces,
            ));
            $result['recovered']++;
            $rejected = [...$rejected, ...$part['rejected']];
        }

        $result['rejected'] = $rejected;

        return $result;
    }

    /**
     * @param list<string> $texts
     *
     * @return list<string>
     */
    private function call(array $texts, string $from, string $to, Format $format): array
    {
        // An engine writes "&thinsp;" back as "&amp;thinsp;": it gets the character of an entity.
        if ($format === Format::Html) {
            $texts = array_map(Entities::decodeHtml(...), $texts);
        }

        $translations = array_values($this->translator->translate($texts, $from, $to, $format));

        if (count($translations) !== count($texts)) {
            throw new TranslatorException(sprintf(
                'The translator gave %d translations for %d texts.',
                count($translations),
                count($texts),
            ));
        }

        return $translations;
    }
}
