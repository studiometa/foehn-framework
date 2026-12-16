<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Options;

use Studiometa\Foehn\Settings\Settings;
use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Content\Outcome;
use Studiometa\Foehn\Translate\Content\SegmentTranslator;
use Studiometa\Foehn\Translate\Content\Status;

/**
 * Translates the translatable settings of Føhn (`Setting::string(translatable: true)`).
 *
 * The source is the value of the default language. The translation is the value of the language, as a person
 * saves it on the settings page, with the sanitiser of the setting. Føhn translates a setting only when its
 * translation is empty, or when Føhn wrote it and nobody changed it. It keeps a record of what it wrote
 * in the option {@see self::RECORD}: the digest of the source and the digest of the translation, for each language.
 * A setting is "outdated" when its source changed since, and "edited" when a person wrote or changed the
 * translation. A setting with a select (it has options) cannot be translatable, and a setting that is not
 * text is not translatable either, so there is nothing to skip.
 */
final readonly class SettingTranslator
{
    /**
     * The option that records what Føhn wrote: language => setting => the digests of the source and of the translation.
     */
    public const string RECORD = 'foehn_translate_settings';

    /**
     * The settings to translate: the translatable ones that have a text in the default language.
     *
     * @return list<string> The names.
     */
    public function names(): array
    {
        return array_values(array_filter(
            array_map(strval(...), array_keys(Settings::translatable())),
            static fn(string $name): bool => Texts::wanted(Settings::source($name)),
        ));
    }

    /**
     * The state of the translation of a setting in a language.
     */
    public function status(string $name, string $code): Status
    {
        $value = $this->value($name, $code);

        if ($value === '') {
            return Status::Untranslated;
        }

        $written = $this->record()[$code][$name] ?? null;

        // No record: Føhn never wrote the translation. Another digest: a person changed it.
        if ($written === null) {
            return Status::Unmanaged;
        }

        if ($written['value'] !== sha1($value)) {
            return Status::Edited;
        }

        return $written['source'] === sha1(Settings::source($name)) ? Status::Translated : Status::Outdated;
    }

    /**
     * Whether Føhn wrote the translation of a setting, a person changed it, and the source changed since.
     *
     * A run never overwrites it, so a person must check it.
     */
    public function editedOutdated(string $name, string $code): bool
    {
        $value = $this->value($name, $code);
        $written = $this->record()[$code][$name] ?? null;

        return (
            $value !== ''
            && $written !== null
            && $written['value'] !== sha1($value)
            && $written['source'] !== sha1(Settings::source($name))
        );
    }

    /**
     * Translate a setting, when it has no translation or when Føhn wrote it and nobody changed it.
     *
     * @throws \Studiometa\Foehn\Translate\Exceptions\IncompleteException When the time budget ends or the memory lacks a text and there is no translator.
     * @throws \Studiometa\Foehn\Translate\Exceptions\TranslatorException When the translator fails.
     */
    public function translate(string $name, TargetLanguage $language, SegmentTranslator $segments): Outcome
    {
        $status = $this->status($name, $language->code);

        if ($status->isHuman()) {
            // A setting that Føhn wrote teaches the memory when a person changes it, while its source is the same.
            $written = $this->record()[$language->code][$name] ?? null;

            if ($written !== null && $written['source'] === sha1(Settings::source($name))) {
                $segments->harvest->learn(
                    'setting ' . $name,
                    Texts::segments(Settings::source($name)),
                    Texts::segments($this->value($name, $language->code)),
                );
            }

            return Outcome::leftAlone($status);
        }

        if ($status === Status::Translated) {
            return Outcome::UpToDate;
        }

        $source = Settings::source($name);
        $translation = Texts::translate([$source], $segments)[$source];

        // A write that changes nothing returns false too: it is a failure only when the value is not the translation.
        if (
            !Settings::store($name, $language->code, $translation)
            && $this->value($name, $language->code) !== $translation
        ) {
            return Outcome::Failed;
        }

        // The digest is of the value as WordPress stored it: the sanitiser of the setting can change it.
        $record = $this->record();
        $record[$language->code][$name] = [
            'source' => sha1($source),
            'value' => sha1($this->value($name, $language->code)),
        ];
        update_option(self::RECORD, $record, false);

        return $status === Status::Untranslated ? Outcome::Created : Outcome::Updated;
    }

    private function value(string $name, string $code): string
    {
        $value = Settings::stored($name, $code);

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * @return array<string, array<string, array{source: string, value: string}>>
     */
    private function record(): array
    {
        $record = get_option(self::RECORD, []);

        /** @var array<string, array<string, array{source: string, value: string}>> */
        return is_array($record) ? $record : [];
    }
}
