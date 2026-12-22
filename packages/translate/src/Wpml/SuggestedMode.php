<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Wpml;

use Studiometa\Foehn\Translations\TranslationMode;

/**
 * The mode that Føhn suggests for a field with no declaration, from the type of the field.
 *
 * It is a suggestion for a person to read, and Føhn never applies it. The reasons are in the translation guide.
 */
final class SuggestedMode
{
    /**
     * @var array<string, TranslationMode>
     */
    private const array BY_TYPE = [
        // Text that a visitor reads.
        'text' => TranslationMode::Translate,
        'textarea' => TranslationMode::Translate,
        'wysiwyg' => TranslationMode::Translate,
        // The title of a link is text, and its URL is kept.
        'link' => TranslationMode::Translate,
        // A structured list, such as a FAQ or a list of specifications: the rows follow the source.
        'repeater' => TranslationMode::Translate,
        // Values that are the same in each language.
        'number' => TranslationMode::Copy,
        'range' => TranslationMode::Copy,
        'integer' => TranslationMode::Copy,
        'boolean' => TranslationMode::Copy,
        'true_false' => TranslationMode::Copy,
        'checkbox' => TranslationMode::Copy,
        'select' => TranslationMode::Copy,
        'radio' => TranslationMode::Copy,
        'button_group' => TranslationMode::Copy,
        'date_picker' => TranslationMode::Copy,
        'date_time_picker' => TranslationMode::Copy,
        'time_picker' => TranslationMode::Copy,
        'color_picker' => TranslationMode::Copy,
        'email' => TranslationMode::Copy,
        'url' => TranslationMode::Copy,
        'tel' => TranslationMode::Copy,
        'oembed' => TranslationMode::Copy,
        'google_map' => TranslationMode::Copy,
        // A file has no language.
        'image' => TranslationMode::Copy,
        'file' => TranslationMode::Copy,
        'gallery' => TranslationMode::Copy,
        // Polylang free does not map an id to its translation, so the translation keeps the id of the source.
        'post_object' => TranslationMode::Copy,
        'relationship' => TranslationMode::Copy,
        'page_link' => TranslationMode::Copy,
        'taxonomy' => TranslationMode::Copy,
        'user' => TranslationMode::Copy,
    ];

    /**
     * The suggested mode of a field, or null when there is none: a flexible content and a type that Føhn
     * does not know are a choice of the project.
     *
     * A field whose name is "id" or ends with "_id" holds an identifier, so it is copied, whatever its type. The
     * name is the last part of the key, after the last "_*_" of a row.
     */
    public static function for(string $type, string $key = ''): ?TranslationMode
    {
        $parts = explode('_*_', $key);
        $name = (string) end($parts);

        if ($name === 'id' || str_ends_with($name, '_id')) {
            return TranslationMode::Copy;
        }

        return self::BY_TYPE[$type] ?? null;
    }
}
