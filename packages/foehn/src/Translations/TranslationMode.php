<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translations;

/**
 * How a field is handled when its post or term is translated.
 *
 * The first four cases are the actions of `wpml-config.xml`, the format that WPML and Polylang read. A project
 * declares the mode on the field (`#[AsPostMeta(translation: ...)]`, or the `translation` setting of an ACF
 * field), and studiometa/foehn-translate writes `wpml-config.xml` from these declarations.
 *
 * `TranslateOnce` is a mode of Føhn. The text is translated when the translation is created. After that, the
 * translation owns the field: it is never overwritten, and a change of the source does not make it outdated.
 * `wpml-config.xml` has no such action, so the file says `copy-once`.
 */
enum TranslationMode: string
{
    /** The translation has its own value. Føhn translates the text again when the source changes. */
    case Translate = 'translate';

    /** The translation always has the value of the source. */
    case Copy = 'copy';

    /** The translation has the value of the source when it is created, and then its own value. */
    case CopyOnce = 'copy-once';

    /** The field is not copied and not translated. */
    case Ignore = 'ignore';

    /** The text is translated when the translation is created, and then the translation owns the field. */
    case TranslateOnce = 'translate-once';

    /**
     * The action that `wpml-config.xml` gets for this mode.
     */
    public function wpmlAction(): string
    {
        return $this === self::TranslateOnce ? self::CopyOnce->value : $this->value;
    }

    /**
     * Whether Føhn translates the text of the field.
     */
    public function translatesText(): bool
    {
        return $this === self::Translate || $this === self::TranslateOnce;
    }

    /**
     * Whether the translation owns the field after it is created.
     */
    public function isOnce(): bool
    {
        return $this === self::TranslateOnce || $this === self::CopyOnce;
    }

    /**
     * The mode of a setting that can be the enum or its value, as an ACF setting can be after it went through
     * an array or JSON. Null when there is no mode or when the value is not one.
     */
    public static function fromSetting(mixed $value): ?self
    {
        if ($value instanceof self) {
            return $value;
        }

        return is_string($value) ? self::tryFrom($value) : null;
    }

    /**
     * The mode of a WPML preference, the number that ACF fields have in `wpml_cf_preferences`: 0 ignores the
     * field, 1 copies it, 2 translates it and 3 copies it once. Null when there is no preference.
     */
    public static function fromWpmlPreference(mixed $value): ?self
    {
        if (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
            return null;
        }

        return match ((int) $value) {
            0 => self::Ignore,
            1 => self::Copy,
            2 => self::Translate,
            3 => self::CopyOnce,
            default => null,
        };
    }
}
