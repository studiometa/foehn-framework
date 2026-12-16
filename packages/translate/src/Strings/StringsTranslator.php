<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Strings;

use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Contracts\Translator;
use Studiometa\Foehn\Translate\Exceptions\TranslatorException;
use Studiometa\Foehn\Translate\Format;
use Studiometa\Foehn\Translate\Memory\TranslationMemory;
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
 * read as the plural.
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

        foreach ($strings as $key => $string) {
            if (array_key_exists($key, $shipped['entries'])) {
                $humanCount++;

                continue;
            }

            foreach ([$string->singular, $string->plural] as $text) {
                if ($text === null) {
                    continue;
                }

                $needed[Format::of($text)->value][$text] = true;
            }
        }

        /** @var array<string, array<string, string>> $found The translation of each text, by format. */
        $found = [];

        foreach ($needed as $format => $set) {
            $found[$format] = $this->memory->getMany($from, $to, Format::from($format), self::texts($set));
        }

        $remembered = $this->covered($strings, $shipped['entries'], $found, 2);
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

                    $translations = $translator->translate($batch, $from, $to, Format::from($format));

                    if (count($translations) !== count($batch)) {
                        throw new TranslatorException(sprintf(
                            'The translator gave %d translations for %d texts.',
                            count($translations),
                            count($batch),
                        ));
                    }

                    $valid = [];

                    foreach ($batch as $position => $source) {
                        $problem = $this->validator->problem($source, $translations[$position]);

                        if ($problem !== null) {
                            $rejected[] = [
                                'source' => $source,
                                'translation' => $translations[$position],
                                'reason' => $problem,
                            ];

                            continue;
                        }

                        $valid[$source] = $translations[$position];
                        $found[$format][$source] = $translations[$position];
                    }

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

            $message = $this->message($string, $found, $forms);

            if ($message === null) {
                $untranslated++;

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
     */
    private function covered(array $strings, array $shipped, array $found, int $forms): int
    {
        $count = 0;

        foreach ($strings as $key => $string) {
            if (!(!array_key_exists($key, $shipped) && $this->message($string, $found, $forms) !== null)) {
                continue;
            }

            $count++;
        }

        return $count;
    }

    /**
     * The message of a string: its translation, or the forms of a plural joined with NUL. Null when a text
     * of the string has no translation.
     *
     * @param array<string, array<string, string>> $found
     */
    private function message(ExtractedString $string, array $found, int $forms): ?string
    {
        $singular = $found[Format::of($string->singular)->value][$string->singular] ?? null;

        if ($singular === null) {
            return null;
        }

        if ($string->plural === null) {
            return $singular;
        }

        $plural = $found[Format::of($string->plural)->value][$string->plural] ?? null;

        if ($plural === null) {
            return null;
        }

        return implode("\0", [$singular, ...array_fill(0, max(0, $forms - 1), $plural)]);
    }
}
