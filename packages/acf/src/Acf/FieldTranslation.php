<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Acf;

use Studiometa\Foehn\Translations\TranslationMode;

/**
 * The `translation` setting of the fields of an ACF field group.
 *
 * A field says how it is translated with a setting of its own:
 * ```php
 * $fields->addText('subtitle', ['translation' => TranslationMode::Translate]);
 * $fields->addImage('photo', ['translation' => 'copy']);
 * ```
 *
 * ACF stores a field as an array, and a field group can go to JSON, so the setting is stored as the string of
 * the mode. This class changes the enum to its string, in the fields, the sub fields and the layouts of a
 * flexible content. A field with no setting gets the default of its group, or the setting of the group field that
 * contains it. A value that is not a mode is removed, so the field is "not declared".
 */
final class FieldTranslation
{
    /** The field types that store nothing, so that they have no mode. */
    private const array WITHOUT_VALUE = ['tab', 'message', 'accordion'];

    /**
     * @param array<string, mixed> $config The field group, as `FieldsBuilder::build()` gives it.
     * @param TranslationMode|null $default The mode of the fields that declare none.
     *
     * @return array<string, mixed>
     */
    public static function apply(array $config, ?TranslationMode $default = null): array
    {
        if (is_array($config['fields'] ?? null)) {
            $config['fields'] = self::fields($config['fields'], $default);
        }

        return $config;
    }

    /**
     * @param array<array-key, mixed> $fields
     *
     * @return array<array-key, mixed>
     */
    private static function fields(array $fields, ?TranslationMode $default): array
    {
        foreach ($fields as $index => $field) {
            if (!is_array($field)) {
                continue;
            }

            /** @var array<string, mixed> $field */
            $fields[$index] = self::field($field, $default);
        }

        return $fields;
    }

    /**
     * @param array<string, mixed> $field
     *
     * @return array<string, mixed>
     */
    private static function field(array $field, ?TranslationMode $default): array
    {
        $type = (string) ($field['type'] ?? '');

        if (in_array($type, self::WITHOUT_VALUE, true)) {
            unset($field['translation']);

            return $field;
        }

        $mode = TranslationMode::fromSetting($field['translation'] ?? null) ?? $default;

        if ($mode === null) {
            unset($field['translation']);
        } else {
            $field['translation'] = $mode->value;
        }

        // A group has no value of its own: its mode is the default of its sub fields. The sub fields of a
        // repeater or of a flexible content have their own modes: the mode of the field is for its structure.
        $inherit = $type === 'group' ? $mode : $default;

        if (is_array($field['sub_fields'] ?? null)) {
            $field['sub_fields'] = self::fields($field['sub_fields'], $inherit);
        }

        if (is_array($field['layouts'] ?? null)) {
            $layouts = [];

            foreach ($field['layouts'] as $key => $layout) {
                if (is_array($layout) && is_array($layout['sub_fields'] ?? null)) {
                    $layout['sub_fields'] = self::fields($layout['sub_fields'], $inherit);
                }

                $layouts[$key] = $layout;
            }

            $field['layouts'] = $layouts;
        }

        return $field;
    }
}
