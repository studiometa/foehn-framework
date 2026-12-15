<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Blocks;

use Studiometa\Foehn\Helpers\Env;

/**
 * Splits a block attribute schema into its WordPress registration part
 * and its editor UI part.
 *
 * A Foehn block declares its attributes with the standard WordPress keys
 * (type, default, enum, ...) plus a few UI-only keys (control, label, help,
 * options) which describe how the editor sidebar renders the attribute.
 * WordPress must never see the UI-only keys, and the editor must never
 * guess the UI from the raw schema. This class is the single translation point.
 */
final class BlockAttributeSchema
{
    /**
     * UI-only keys, stripped before the schema reaches WordPress.
     */
    private const array UI_KEYS = [
        'control',
        'label',
        'help',
        'placeholder',
        'options',
        'allowedTypes',
        'postTypes',
        'translatable',
    ];

    /**
     * Controls the editor knows how to render.
     */
    private const array SUPPORTED_CONTROLS = [
        'text',
        'textarea',
        // Formatted text (bold, italic, links), stored as HTML. Edited in place
        // on the canvas where the template marks it with block_editable().
        'richtext',
        'toggle',
        'number',
        'select',
        'image',
        'gallery',
        'file',
        'posts',
        // A heading level, 1 to 6, as a select. Also what the pre-publish
        // accessibility checks read as the level of a heading the block renders.
        'headingLevel',
    ];

    /**
     * Choices of a `headingLevel` control whose schema gives none.
     */
    private const array HEADING_LEVELS = [
        ['label' => 'H1', 'value' => 1],
        ['label' => 'H2', 'value' => 2],
        ['label' => 'H3', 'value' => 3],
        ['label' => 'H4', 'value' => 4],
        ['label' => 'H5', 'value' => 5],
        ['label' => 'H6', 'value' => 6],
    ];

    /**
     * The format of the value of each control a translation tool can translate.
     */
    private const array TRANSLATABLE_FORMATS = ['text' => 'text', 'textarea' => 'text', 'richtext' => 'html'];

    /**
     * Controls whose value is a list, and which therefore need an array schema.
     *
     * Named here rather than checked inline because the editor and WordPress have
     * to agree: a `gallery` attribute typed `integer` stores one id, and the
     * editor's second selection is dropped by WordPress without a word.
     */
    private const array LIST_CONTROLS = ['gallery', 'posts'];

    /**
     * Get the schema as WordPress expects it, without the UI-only keys.
     *
     * @param array<string, array<string, mixed>> $attributes
     * @return array<string, array<string, mixed>>
     */
    public static function toRegistration(array $attributes): array
    {
        $registration = [];

        foreach ($attributes as $name => $schema) {
            $registration[$name] = array_diff_key($schema, array_flip(self::UI_KEYS));
        }

        return $registration;
    }

    /**
     * Get the attributes whose value is text that a translation tool can translate.
     *
     * An attribute with the `text`, `textarea` or `richtext` control is translatable,
     * and `'translatable' => false` opts it out. The control is the explicit one, or the
     * one derived from the type: a string without choices is a `text` control. The format
     * tells the tool how to read the value: `text` is plain text, `html` is the HTML of a
     * `richtext` attribute.
     *
     * @param array<string, array<string, mixed>> $attributes
     * @return array<string, 'text'|'html'> The format of each translatable attribute, in schema order
     */
    public static function translatableAttributes(array $attributes): array
    {
        $translatable = [];

        foreach ($attributes as $name => $schema) {
            $control = ($schema['translatable'] ?? true) === false ? null : self::resolveControl($schema, $name);
            $format = self::TRANSLATABLE_FORMATS[$control ?? ''] ?? null;

            if ($format !== null) {
                $translatable[$name] = $format;
            }
        }

        return $translatable;
    }

    /**
     * Get the editor field descriptors, one per attribute, in schema order.
     *
     * The schema `type` travels with the descriptor because the control alone does not
     * carry it: `number` and `integer` share the `number` control, and the editor has
     * to round an integer attribute rather than store a float WordPress would reject.
     *
     * @param array<string, array<string, mixed>> $attributes
     * @return array<string, array{control: string|null, type: string|null, label: string, help: string|null, placeholder: string|null, options: list<array{label: string, value: string|int|float|bool}>|null, allowedTypes: list<string>|null, postTypes: list<string>|null}>
     */
    public static function toEditorFields(array $attributes): array
    {
        $fields = [];

        foreach ($attributes as $name => $schema) {
            $control = self::resolveControl($schema, $name);

            self::warnMistypedListControl($name, $control, $schema);

            $fields[$name] = [
                'control' => $control,
                'type' => is_string($schema['type'] ?? null) ? $schema['type'] : null,
                'label' => is_string($schema['label'] ?? null) ? $schema['label'] : self::humanize($name),
                'help' => is_string($schema['help'] ?? null) ? $schema['help'] : null,
                // Shown in an empty in-place editor on the canvas.
                'placeholder' => is_string($schema['placeholder'] ?? null) ? $schema['placeholder'] : null,
                'options' => match ($control) {
                    'select' => self::resolveOptions($schema),
                    // `options` or `enum` can restrict the levels, for example to 2 and 3.
                    'headingLevel' => self::resolveOptions($schema) ?? self::HEADING_LEVELS,
                    default => null,
                },
                // Which media the picker offers, for `file` and `gallery`. Null lets
                // the editor apply its own default — images for a gallery, anything
                // for a file.
                'allowedTypes' => self::resolveStringList($schema, 'allowedTypes'),
                // Which post types the `posts` picker searches. Null means every
                // public one, which is what an unqualified "related content" means.
                'postTypes' => self::resolveStringList($schema, 'postTypes'),
            ];
        }

        return $fields;
    }

    /**
     * Resolve the control to use for a single attribute.
     *
     * An explicit control wins, but only when the editor supports it. An unsupported
     * one falls back to the type derived control and says so, because silently
     * dropping an explicit instruction leaves nothing to grep for.
     *
     * @param array<string, mixed> $schema
     */
    private static function resolveControl(array $schema, string $name): ?string
    {
        /** @var mixed $control */
        $control = $schema['control'] ?? null;

        if ($control !== null) {
            if (is_string($control) && in_array($control, self::SUPPORTED_CONTROLS, true)) {
                return $control;
            }

            self::warnUnsupportedControl($name, $control);
        }

        $hasChoices = ($schema['options'] ?? null) !== null || ($schema['enum'] ?? null) !== null;

        return match ($schema['type'] ?? null) {
            'string' => $hasChoices ? 'select' : 'text',
            'boolean' => 'toggle',
            'number', 'integer' => 'number',
            default => null,
        };
    }

    /**
     * A UI-only key whose value should be a list of strings, or null.
     *
     * @param array<string, mixed> $schema
     * @return list<string>|null
     */
    private static function resolveStringList(array $schema, string $key): ?array
    {
        if (!is_array($schema[$key] ?? null)) {
            return null;
        }

        $values = [];

        /** @var mixed $value */
        foreach ($schema[$key] as $value) {
            if (!is_string($value) || $value === '') {
                continue;
            }

            $values[] = $value;
        }

        return $values === [] ? null : $values;
    }

    /**
     * Report a list control declared on a schema that cannot hold a list.
     *
     * `gallery` and `posts` store several ids. WordPress validates a block
     * attribute against its schema and replaces a mismatch with the default, so a
     * gallery typed `integer` loses every selection but the editor still shows
     * them until the post is reloaded — a bug that looks like the editor and reads
     * like data loss.
     *
     * @param array<string, mixed> $schema
     */
    private static function warnMistypedListControl(string $name, ?string $control, array $schema): void
    {
        if (!Env::isDebug() || !in_array($control, self::LIST_CONTROLS, true)) {
            return;
        }

        if (($schema['type'] ?? null) === 'array') {
            return;
        }

        trigger_error(
            sprintf(
                '[Foehn] Block attribute "%s" uses the "%s" control, which stores a list, '
                . 'but its type is "%s". Declare it as an array, for example '
                . "['type' => 'array', 'items' => ['type' => 'integer'], 'default' => []].",
                $name,
                $control,
                is_string($schema['type'] ?? null) ? $schema['type'] : get_debug_type($schema['type'] ?? null),
            ),
            E_USER_WARNING,
        );
    }

    /**
     * Report an explicit control the editor cannot render.
     *
     * Debug gated like every other Foehn developer warning: it is an authoring
     * mistake, not a runtime condition an editor can act on.
     */
    private static function warnUnsupportedControl(string $name, mixed $control): void
    {
        if (!Env::isDebug()) {
            return;
        }

        trigger_error(
            sprintf(
                '[Foehn] Unsupported control "%s" on block attribute "%s". Supported controls: %s. '
                . 'Falling back to the control derived from the attribute type.',
                is_string($control) ? $control : get_debug_type($control),
                $name,
                implode(', ', self::SUPPORTED_CONTROLS),
            ),
            E_USER_WARNING,
        );
    }

    /**
     * Normalize the choices of a select attribute to a list of label/value pairs.
     *
     * Three shapes are accepted:
     * - a plain list of raw values: ['small', 'large']
     * - an associative value => label map: ['sm' => 'Small', 'lg' => 'Large']
     * - an already normalized list of ['label' => ..., 'value' => ...] arrays
     *
     * @param array<string, mixed> $schema
     * @return list<array{label: string, value: string|int|float|bool}>|null
     */
    private static function resolveOptions(array $schema): ?array
    {
        $type = is_string($schema['type'] ?? null) ? $schema['type'] : null;

        if (is_array($schema['options'] ?? null)) {
            $options = [];

            // A list has no meaningful keys, so its values are the choices themselves.
            // Reading the key instead would store array indices in the attribute.
            $isList = array_is_list($schema['options']);

            /** @var mixed $option */
            foreach ($schema['options'] as $key => $option) {
                if (is_array($option) && ($option['value'] ?? null) !== null) {
                    $options[] = [
                        'label' => self::toLabel($option['label'] ?? $option['value']),
                        'value' => self::toValue($option['value'], $type),
                    ];

                    continue;
                }

                $options[] = [
                    'label' => self::toLabel($option),
                    'value' => self::toValue($isList ? $option : $key, $type),
                ];
            }

            return $options;
        }

        if (is_array($schema['enum'] ?? null)) {
            $options = [];

            /** @var mixed $value */
            foreach ($schema['enum'] as $value) {
                $options[] = [
                    'label' => self::toLabel($value),
                    'value' => self::toValue($value, $type),
                ];
            }

            return $options;
        }

        return null;
    }

    /**
     * Coerce a raw label to a string.
     */
    private static function toLabel(mixed $label): string
    {
        return is_scalar($label) ? (string) $label : '';
    }

    /**
     * Coerce a raw choice value to a JSON friendly scalar of the declared type.
     *
     * The type matters: WordPress validates a select value against the attribute
     * schema both in the block renderer REST endpoint and in
     * WP_Block_Type::prepare_attributes_for_render(). A value of the wrong type is
     * dropped and replaced by the default, so the editor and the front end would
     * silently disagree.
     */
    private static function toValue(mixed $value, ?string $type): string|int|float|bool
    {
        $scalar = is_scalar($value) ? $value : self::toLabel($value);

        return match ($type) {
            'string' => is_string($scalar) ? $scalar : self::toLabel($scalar),
            'integer' => is_numeric($scalar) ? (int) $scalar : $scalar,
            'number' => is_numeric($scalar) ? (float) $scalar : $scalar,
            'boolean' => (bool) $scalar,
            default => $scalar,
        };
    }

    /**
     * Turn an attribute key into a human readable label.
     *
     * Handles both snake_case and camelCase: 'ctaLabel' => 'Cta label',
     * 'image_id' => 'Image id'.
     */
    private static function humanize(string $name): string
    {
        $words = preg_replace('/(?<!^)[A-Z]/', ' $0', $name) ?? $name;
        $words = str_replace(['_', '-'], ' ', $words);
        $words = trim(preg_replace('/\s+/', ' ', $words) ?? $words);

        return ucfirst(strtolower($words));
    }
}
