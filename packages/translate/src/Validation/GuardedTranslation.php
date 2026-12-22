<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Validation;

use Studiometa\Foehn\Translate\Contracts\Translator;
use Studiometa\Foehn\Translate\Exceptions\TranslatorException;
use Studiometa\Foehn\Translate\Format;

/**
 * Translates a batch of texts and keeps only the translations that are valid.
 *
 * The first try gives the texts to the translator as they are, or with a sample number for the placeholder
 * ({@see Placeholders::sample()}). A translation that fails the checks of {@see TranslationValidator} gets a second
 * try, with a marker in place of each placeholder ({@see Placeholders::protect()}). A text that fails twice is
 * rejected, with the reason of the second try.
 */
final readonly class GuardedTranslation
{
    public function __construct(
        private Translator $translator,
        private TranslationValidator $validator = new TranslationValidator(),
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

        foreach ($batch as $source) {
            $sample = array_key_exists($source, $samples) ? Placeholders::sample($source, $samples[$source]) : null;
            $prepared[] = $sample[0] ?? $source;
            $placeholders[$source] = $sample[1] ?? null;
        }

        $translations = $this->call($prepared, $from, $to, $format);
        $valid = [];
        $failed = [];

        foreach ($batch as $position => $source) {
            $translation = $translations[$position];
            $number = $placeholders[$source] !== null ? $samples[$source] ?? 0 : 0;

            if ($placeholders[$source] !== null) {
                $translation = Placeholders::unsample($translation, $placeholders[$source], $number);
            }

            $problem = $translation === null
                ? 'the number of the sample is lost'
                : $this->validator->problem($source, $translation);

            if ($translation !== null && $problem === null) {
                $valid[$source] = $translation;

                continue;
            }

            $failed[$source] = [$translation ?? $translations[$position], (string) $problem];
        }

        $recovered = 0;
        $rejected = [];
        $retry = [];

        foreach ($failed as $source => [$translation, $problem]) {
            $source = (string) $source;
            $protected = Placeholders::protect($source);

            if ($protected === null) {
                $rejected[] = ['source' => $source, 'translation' => $translation, 'reason' => $problem];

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
     * @param list<string> $texts
     *
     * @return list<string>
     */
    private function call(array $texts, string $from, string $to, Format $format): array
    {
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
