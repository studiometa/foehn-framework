<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Options;

use PLL_Admin_Strings;
use PLL_Base;
use PLL_Language;
use PLL_MO;
use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Content\Outcome;
use Studiometa\Foehn\Translate\Content\SegmentTranslator;
use Studiometa\Foehn\Translate\Content\Status;
use Studiometa\Foehn\Translate\Exceptions\TranslatorException;
use Studiometa\Foehn\Translate\Exceptions\UnavailableException;

/**
 * Translates the strings that Polylang manages in "Languages > Translations": the site title, the tagline, the strings
 * that themes and plugins register with `pll_register_string()`, the options that `wpml-config.xml` lists in
 * `<admin-texts>`, and the titles and texts of widgets.
 *
 * The list is the one of the screen: `PLL_Admin_Strings::get_strings()`. Under WP-CLI, Polylang runs its admin
 * code, so `pll_register_string()` works, and the code that registers on `init` has run. The date and time formats are
 * not texts, so they are left out.
 *
 * Polylang stores the translations of a language in its language term, with `PLL_MO`: one text for each source
 * string. A string with a translation is never changed, as Polylang Pro does. Føhn also keeps a record, in
 * the same term: the digest of each translation that it wrote. A translation that Føhn did not write, or
 * that a person changed, has no matching digest: it is "edited" and Føhn leaves it alone. A source string that
 * changes is a new string for Polylang. For the site title and for the options, Polylang gives the new string the
 * translation of the old one: when Føhn wrote it and nobody changed it, it is "outdated", and Føhn translates the
 * new string again. Føhn removes the old translation when it wrote it and nobody changed it.
 */
final class PolylangStrings
{
    /**
     * The meta of the language term that records what Føhn wrote: the source string => its text and the digest
     * of its translation.
     */
    public const string RECORD = '_foehn_translate_strings';

    /**
     * The strings that are formats, not texts.
     */
    private const array FORMATS = ['date_format', 'time_format'];

    /**
     * @var array<string, RegisteredString>|null The strings, read once: a run asks for them for each string.
     */
    private ?array $sources = null;

    /**
     * The strings to translate, by key.
     *
     * @return array<string, RegisteredString>
     */
    public function sources(): array
    {
        if ($this->sources !== null) {
            return $this->sources;
        }

        $found = [];

        foreach (PLL_Admin_Strings::get_strings() as $string) {
            if (!is_array($string)) {
                continue;
            }

            $text = $string['string'] ?? null;
            $name = $string['name'] ?? '';

            if (
                !is_string($text)
                || !is_string($name)
                || in_array($name, self::FORMATS, true)
                || !Texts::wanted($text)
            ) {
                continue;
            }

            $context = $string['context'] ?? '';
            $found[md5($text)] = new RegisteredString(
                $name,
                $text,
                is_string($context) ? $context : '',
                ($string['multiline'] ?? false) === true,
            );
        }

        return $this->sources = $found;
    }

    /**
     * The state of the translation of a string in a language.
     *
     * The text of a string is its key, so a string whose text changed is a new string with no translation, except
     * when Polylang moved the old translation to it: then the translation is "outdated".
     *
     * @throws UnavailableException When the language is not a language of Polylang.
     */
    public function status(RegisteredString $string, string $code): Status
    {
        $current = $this->mo($code)->translate_if_any($string->text);

        if ($current === '') {
            return Status::Untranslated;
        }

        $record = $this->record($code);
        $digest = sha1($current);
        $written = $record[sha1($string->text)]['digest'] ?? null;

        if ($written !== null) {
            return $written === $digest ? Status::Translated : Status::Edited;
        }

        // Polylang moves the translation of a site title or of an option to the new text when the text changes. It is
        // a translation that Føhn wrote for a text that does not exist any more: the new text needs a new translation.
        $sources = $this->sources();
        $moved = array_any(
            $record,
            static fn(array $entry): bool => $entry['digest'] === $digest
            && !array_key_exists(md5($entry['source']), $sources),
        );

        // No record of this text: Føhn never wrote the translation.
        return $moved ? Status::Outdated : Status::Unmanaged;
    }

    /**
     * Translate a string that has no translation yet, and keep the translation as Polylang does.
     *
     * @throws UnavailableException When the language is not a language of Polylang.
     * @throws \Studiometa\Foehn\Translate\Exceptions\IncompleteException When the time budget ends or the memory lacks a text and there is no translator.
     * @throws TranslatorException When the translator fails.
     */
    public function translate(RegisteredString $string, TargetLanguage $language, SegmentTranslator $segments): Outcome
    {
        $status = $this->status($string, $language->code);

        if ($status->isHuman()) {
            // A string that Føhn wrote teaches the memory when a person changes it.
            if (array_key_exists(sha1($string->text), $this->record($language->code))) {
                $segments->harvest->learn(
                    'string ' . $string->name,
                    Texts::segments($string->text),
                    Texts::segments($this->mo($language->code)->translate_if_any($string->text)),
                );
            }

            return Outcome::leftAlone($status);
        }

        if ($status === Status::Translated) {
            return Outcome::UpToDate;
        }

        $translation = Texts::translate([$string->text], $segments)[$string->text];
        $polylang = $this->language($language->code);
        $mo = new PLL_MO();
        $mo->import_from_db($polylang);

        // The same filter as the screen of Polylang: it removes what the person who saves cannot write.
        $translation = (string) apply_filters(
            'pll_sanitize_string_translation',
            $translation,
            $string->name,
            $string->context,
            $string->text,
            '',
        );
        $mo->add_entry($mo->make_entry($string->text, $translation));

        $record = $this->prune($mo, $this->record($language->code));
        $record[sha1($string->text)] = ['source' => $string->text, 'digest' => sha1($translation)];

        $mo->export_to_db($polylang);
        $this->saveRecord($language->code, $record);

        return $status === Status::Outdated ? Outcome::Updated : Outcome::Created;
    }

    /**
     * Remove the translations that Føhn wrote for strings that do not exist any more, when nobody changed them.
     *
     * @param array<string, array{source: string, digest: string}> $record
     *
     * @return array<string, array{source: string, digest: string}> The record, without the old strings.
     */
    private function prune(PLL_MO $mo, array $record): array
    {
        $sources = $this->sources();

        foreach ($record as $digest => $entry) {
            if (array_key_exists(md5($entry['source']), $sources)) {
                continue;
            }

            if (sha1($mo->translate_if_any($entry['source'])) === $entry['digest']) {
                $mo->delete_entry($entry['source']);
            }

            unset($record[$digest]);
        }

        return $record;
    }

    private function mo(string $code): PLL_MO
    {
        $mo = new PLL_MO();
        $mo->import_from_db($this->language($code));

        return $mo;
    }

    /**
     * @throws UnavailableException
     */
    private function language(string $code): PLL_Language
    {
        /** @var PLL_Base|null $polylang */
        $polylang = function_exists('PLL') ? PLL() : null;
        $language = $polylang?->model->get_language($code);

        return $language instanceof PLL_Language
            ? $language
            : throw new UnavailableException(sprintf('Polylang has no language "%s".', $code));
    }

    /**
     * @return array<string, array{source: string, digest: string}>
     */
    private function record(string $code): array
    {
        $record = json_decode((string) get_term_meta($this->language($code)->term_id, self::RECORD, true), true);

        /** @var array<string, array{source: string, digest: string}> */
        return is_array($record) ? $record : [];
    }

    /**
     * @param array<string, array{source: string, digest: string}> $record
     */
    private function saveRecord(string $code, array $record): void
    {
        update_term_meta(
            $this->language($code)->term_id,
            self::RECORD,
            wp_slash((string) wp_json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
        );
    }
}
