<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Strings;

use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Contracts\Translator;
use Studiometa\Foehn\Translate\Exceptions\TranslatorException;
use Studiometa\Foehn\Translate\Format;
use Studiometa\Foehn\Translate\Memory\TranslationMemory;
use Studiometa\Foehn\Translate\Validation\GuardedTranslation;
use Studiometa\Foehn\Translate\Validation\Placeholders;
use Studiometa\Foehn\Translate\Validation\TranslationValidator;

/**
 * Translates the strings of a theme into one locale.
 *
 * The translations that people wrote win. The others come from the translation memory, and then from
 * the translator. Only a translation that has the placeholders and the tags of its source is kept.
 *
 * A plural string is two texts for the translator: the singular and the plural. The translation of
 * the singular fills the first form, and the translation of the plural fills all the others. That is
 * exact for a language with two forms, and a simplification for one with more: the extra forms
 * read as the plural. A form that has one placeholder goes to the translator with a sample number in its
 * place (1 for the singular, 2 for the plural), so that the two forms are two phrases that agree
 * ("1 minute de lecture", "2 minutes de lecture"). Føhn never mixes the languages: when a form has no valid
 * translation, the whole string stays untranslated, and the rejection is reported.
 */
final class StringsTranslator
{
    public function __construct(
        private readonly TranslationMemory $memory,
        private readonly TranslationValidator $validator = new TranslationValidator(),
        private readonly int $batchSize = 50,
        private readonly int $timeBudget = 0,
    ) {}

    /**
     * @param array<string, ExtractedString> $strings The strings of the theme.
     * @param array{headers: array<string, string>, entries: array<string, string>} $shipped The human translations.
     * @param Translator|null $translator Null reads the translation memory only.
     *
     * @throws TranslatorException When the translator fails. The batches before it stay in the memory.
     */
    public function translate(
        array $strings,
        array $shipped,
        TargetLanguage $language,
        ?Translator $translator,
        string $domain,
    ): LocaleResult {
        $headers = [
            'language' => $language->locale,
            'plural-forms' => PluralForms::forLocale($language->locale),
            'x-generator' => 'studiometa/foehn-translate',
            'domain' => $domain,
            ...$shipped['headers'],
        ];
        $forms = PluralForms::count($headers['plural-forms']);
        $messages = $shipped['entries'];
        $from = $language->from();
        $to = $language->to();

        // The texts that no human translation covers, by format.
        $needed = [Format::Text->value => [], Format::Html->value => []];
        $humanCount = 0;
        $samples = [];
        /** @var array<string, array{string, string}> $twins The sampled plural text and its placeholder, by text. */
        $twins = [];

        foreach ($strings as $key => $string) {
            if (array_key_exists($key, $shipped['entries'])) {
                $humanCount++;

                continue;
            }

            foreach ([$string->singular, $string->plural] as $form => $text) {
                if ($text === null) {
                    continue;
                }

                $needed[Format::of($text)->value][$text] = true;

                if ($string->plural === null) {
                    continue;
                }

                $samples[$text] ??= $form + 1;

                // Two forms with one text cannot have two translations: the plural form is a text of its own.
                $twin = $form === 1 && $text === $string->singular ? Placeholders::sample($text, 2) : null;

                if ($twin !== null) {
                    $needed[Format::of($twin[0])->value][$twin[0]] = true;
                    $twins[$text] = $twin;
                }
            }
        }

        /** @var array<string, array<string, string>> $found The translation of each text, by format. */
        $found = [];

        foreach ($needed as $format => $set) {
            $found[$format] = $this->memory->getMany($from, $to, Format::from($format), self::texts($set));
        }

        $remembered = $this->covered($strings, $shipped['entries'], $found, 2, $twins);
        $rejected = [];
        $timedOut = false;

        if ($translator !== null) {
            $deadline = $this->timeBudget > 0 ? hrtime(true) + ($this->timeBudget * 1_000_000_000) : null;

            foreach ($needed as $format => $set) {
                $missing = array_values(array_filter(
                    self::texts($set),
                    static fn(string $text): bool => !array_key_exists($text, $found[$format]),
                ));

                foreach (array_chunk($missing, max(1, $this->batchSize)) as $batch) {
                    if ($deadline !== null && hrtime(true) > $deadline) {
                        $timedOut = true;

                        break 2;
                    }

                    $result = new GuardedTranslation($translator, $this->validator)->translate(
                        $batch,
                        $from,
                        $to,
                        Format::from($format),
                        $samples,
                    );
                    $valid = $result['valid'];
                    $rejected = [...$rejected, ...$result['rejected']];
                    $found[$format] = array_replace($found[$format], $valid);

                    $this->memory->putMany(
                        $from,
                        $to,
                        Format::from($format),
                        $valid,
                        $translator->name(),
                        $translator->version(),
                    );
                }
            }
        }

        /** @var array<string, array<string, string>> $found */
        $found = array_map(static fn(array $texts): array => array_map(
            static fn(string $text): string => (string) apply_filters('foehn/translate/text', $text, $to),
            $texts,
        ), $found);

        $translatedHere = 0;
        $untranslated = 0;

        foreach ($strings as $key => $string) {
            if (array_key_exists($key, $shipped['entries'])) {
                continue;
            }

            $message = $this->message($string, $found, $forms, $twins);

            if ($message === null) {
                $untranslated++;
                $lost = $this->lostTwin($string, $found, $twins);

                if ($lost !== null) {
                    $rejected[] = $lost;
                }

                continue;
            }

            $messages[$key] = $message;
            $translatedHere++;
        }

        return new LocaleResult(
            $headers,
            $messages,
            $humanCount,
            $remembered,
            $translatedHere - $remembered,
            count($rejected),
            $untranslated,
            $timedOut,
            $rejected,
        );
    }

    /**
     * The texts of a set, as strings: PHP turns a key like "2026" into an integer.
     *
     * @param array<array-key, true> $set
     *
     * @return list<string>
     */
    private static function texts(array $set): array
    {
        $texts = [];

        foreach (array_keys($set) as $text) {
            $texts[] = (string) $text;
        }

        return $texts;
    }

    /**
     * The strings with no human translation that the found translations cover.
     *
     * @param array<string, ExtractedString> $strings
     * @param array<string, string> $shipped
     * @param array<string, array<string, string>> $found
     * @param array<string, array{string, string}> $twins
     */
    private function covered(array $strings, array $shipped, array $found, int $forms, array $twins): int
    {
        $count = 0;

        foreach ($strings as $key => $string) {
            if (!(!array_key_exists($key, $shipped) && $this->message($string, $found, $forms, $twins) !== null)) {
                continue;
            }

            $count++;
        }

        return $count;
    }

    /**
     * The plural form of a string whose two forms are one text: the translation of the text with the number 2, with
     * the placeholder back. Null when there is none, or when the number is lost.
     *
     * @param array<string, array<string, string>> $found
     * @param array<string, array{string, string}> $twins
     */
    private function twin(string $text, array $found, array $twins): ?string
    {
        [$sampled, $placeholder] = $twins[$text];
        $translation = $found[Format::of($sampled)->value][$sampled] ?? null;

        return $translation === null ? null : Placeholders::unsample($translation, $placeholder, 2);
    }

    /**
     * The rejection of a plural form that has a translation, whose number is lost. Null for any other string.
     *
     * @param array<string, array<string, string>> $found
     * @param array<string, array{string, string}> $twins
     *
     * @return array{source: string, translation: string, reason: string}|null
     */
    private function lostTwin(ExtractedString $string, array $found, array $twins): ?array
    {
        if (
            $string->plural === null
            || $string->plural !== $string->singular
            || !array_key_exists($string->plural, $twins)
        ) {
            return null;
        }

        $sampled = $twins[$string->plural][0];
        $translation = $found[Format::of($sampled)->value][$sampled] ?? null;

        if ($translation === null || $this->twin($string->plural, $found, $twins) !== null) {
            return null;
        }

        return ['source' => $sampled, 'translation' => $translation, 'reason' => 'the number of the sample is lost'];
    }

    /**
     * The message of a string: its translation, or the forms of a plural joined with NUL. Null when a text
     * of the string has no translation.
     *
     * @param array<string, array<string, string>> $found
     * @param array<string, array{string, string}> $twins
     */
    private function message(ExtractedString $string, array $found, int $forms, array $twins): ?string
    {
        $singular = $found[Format::of($string->singular)->value][$string->singular] ?? null;

        if ($singular === null) {
            return null;
        }

        if ($string->plural === null) {
            return $singular;
        }

        $plural = $found[Format::of($string->plural)->value][$string->plural] ?? null;

        if (array_key_exists($string->plural, $twins) && $string->plural === $string->singular) {
            $plural = $this->twin($string->plural, $found, $twins);
        }

        if ($plural === null) {
            return null;
        }

        return implode("\0", [$singular, ...array_fill(0, max(0, $forms - 1), $plural)]);
    }
}
