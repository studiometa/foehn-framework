<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Options;

use InvalidArgumentException;
use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Content\Outcome;
use Studiometa\Foehn\Translate\Content\SegmentTranslator;
use Studiometa\Foehn\Translate\Content\Status;

/**
 * Translates the options of a site: the strings of Polylang ({@see PolylangStrings}) and the translatable
 * settings of Føhn ({@see SettingTranslator}).
 *
 * An option has a key: `string:<md5 of the text>` for a string of Polylang, and `setting:<name>` for a setting.
 */
final readonly class OptionsTranslator
{
    public function __construct(
        private PolylangStrings $strings = new PolylangStrings(),
        private SettingTranslator $settings = new SettingTranslator(),
    ) {}

    /**
     * The keys of the options to translate: the strings first, then the settings.
     *
     * @return list<string>
     */
    public function sources(): array
    {
        return [
            ...array_map(static fn(string $key): string => 'string:' . $key, array_keys($this->strings->sources())),
            ...array_map(static fn(string $name): string => 'setting:' . $name, $this->settings->names()),
        ];
    }

    /**
     * A short name for the output: the name of the string, or of the setting, with its kind.
     */
    public function label(string $key): string
    {
        [$kind, $id] = explode(':', $key, 2) + ['', ''];

        return $kind === 'string' ? 'string:' . ($this->strings->sources()[$id]->name ?? $id) : $key;
    }

    /**
     * The kind of an option, `string` or `setting`.
     */
    public static function kind(string $key): string
    {
        return explode(':', $key, 2)[0];
    }

    public function status(string $key, string $code): Status
    {
        [$kind, $id] = explode(':', $key, 2) + ['', ''];

        return $kind === 'setting'
            ? $this->settings->status($id, $code)
            : $this->strings->status($this->string($id), $code);
    }

    /**
     * Whether a person changed the translation of an option and the source changed since. Only a setting can be
     * both: Polylang moves the translation of a string to its new text, and the status of the string tells it.
     */
    public function editedOutdated(string $key, string $code): bool
    {
        [$kind, $id] = explode(':', $key, 2) + ['', ''];

        return $kind === 'setting' && $this->settings->editedOutdated($id, $code);
    }

    /**
     * @throws \Studiometa\Foehn\Translate\Exceptions\UnavailableException When the language is not a language of Polylang.
     * @throws \Studiometa\Foehn\Translate\Exceptions\IncompleteException When the time budget ends or the memory lacks a text and there is no translator.
     * @throws \Studiometa\Foehn\Translate\Exceptions\TranslatorException When the translator fails.
     */
    public function translate(string $key, TargetLanguage $language, SegmentTranslator $segments): Outcome
    {
        [$kind, $id] = explode(':', $key, 2) + ['', ''];

        return $kind === 'setting'
            ? $this->settings->translate($id, $language, $segments)
            : $this->strings->translate($this->string($id), $language, $segments);
    }

    private function string(string $id): RegisteredString
    {
        return (
            $this->strings->sources()[$id] ?? throw new InvalidArgumentException(sprintf(
                'Polylang has no registered string "%s".',
                $id,
            ))
        );
    }
}
