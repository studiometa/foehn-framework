<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Blocks;

/**
 * The block attributes whose value is text that a translation tool can translate.
 *
 * An attribute with the `text`, `textarea` or `richtext` control is translatable, and
 * `'translatable' => false` opts it out. The control is the explicit one, or the one
 * derived from the type ({@see BlockAttributeSchema::resolveControl()}): a string without
 * choices is a `text` control, so a URL, an anchor or an icon name opts out.
 *
 * The format tells the tool how to read the value: `text` is plain text, `html` is the
 * HTML of a `richtext` attribute.
 */
final class TranslatableAttributes
{
    private const array FORMATS = ['text' => 'text', 'textarea' => 'text', 'richtext' => 'html'];

    /**
     * @param array<string, array<string, mixed>> $attributes
     * @return array<string, 'text'|'html'> The format of each translatable attribute, in schema order
     */
    public static function of(array $attributes): array
    {
        $translatable = [];

        foreach ($attributes as $name => $schema) {
            $control = ($schema['translatable'] ?? true) === false
                ? null
                : BlockAttributeSchema::resolveControl($schema, $name);
            $format = self::FORMATS[$control ?? ''] ?? null;

            if ($format !== null) {
                $translatable[$name] = $format;
            }
        }

        return $translatable;
    }
}
