<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Content;

use Closure;
use Studiometa\Foehn\Translations\TranslationMode;
use WP_Post;

/**
 * The ACF fields that a project gives a translation mode, as meta keys.
 *
 * The mode of a field is its `translation` setting ({@see TranslationMode}), which Føhn gives to the fields of a
 * field group. When there is none, the WPML preference of ACF is the mode: the key `wpml_cf_preferences` is 0 to
 * ignore the field, 1 to copy it, 2 to translate it and 3 to copy it once. A project that uses it needs no change.
 *
 * A field and its meta key do not have the same name when the field is in a group, a repeater or a flexible
 * content: ACF stores a row as `<name>_<row>_<sub name>`, and a group sub field as `<group>_<sub name>`.
 */
final readonly class AcfFields
{
    /**
     * @param Closure(array<string, mixed>): array<int, array<string, mixed>>|null $groups `acf_get_field_groups()`.
     * @param Closure(array<string, mixed>): array<int, array<string, mixed>>|null $fields `acf_get_fields()`.
     */
    public function __construct(
        private ?Closure $groups = null,
        private ?Closure $fields = null,
    ) {}

    /**
     * The meta keys of the fields whose text is translated, as the post stores them.
     *
     * @return list<string>
     */
    public function keys(WP_Post $post): array
    {
        $keys = [];

        foreach ($this->modes($post) as $mode) {
            if (!(!$mode->container && $mode->mode->translatesText())) {
                continue;
            }

            $keys[] = $mode->key;
        }

        return array_values(array_unique($keys));
    }

    /**
     * The mode of each field that has one, with a key for each row of a repeater or of a flexible content.
     *
     * @return list<FieldMode>
     */
    public function modes(WP_Post $post): array
    {
        $modes = [];

        foreach ($this->groups($post) as $group) {
            $modes = [...$modes, ...$this->walk($post->ID, $this->fields($group), '', false, null)];
        }

        return $modes;
    }

    /**
     * Keep the translated fields out of the meta that Polylang synchronizes, so that a translation never
     * overwrites its source.
     *
     * @param array<array-key, string> $keys
     *
     * @return list<string>
     */
    public function excludeFromSync(array $keys, bool $sync = false, int $from = 0): array
    {
        $post = $sync && $from > 0 ? get_post($from) : null;

        return $post === null ? array_values($keys) : array_values(array_diff($keys, $this->keys($post)));
    }

    /**
     * Copy the ACF references (`_<key>`) of the meta that a translation has, so that ACF reads them as fields.
     * Polylang does not copy a meta whose key starts with an underscore.
     *
     * An ACF field to translate is not in the meta that Polylang copies. When the engine did not change it (its
     * value is empty or the same in the two languages), the value of the source is copied here. The fields in a
     * row of a repeater or of a flexible content are not in the meta that Polylang copies either, because the key
     * has the number of the row: the fields to copy are copied here, and so is the structure of the field.
     *
     * A field that the translation owns (copy once, translate once) is written only when the translation is created.
     *
     * @param positive-int $to
     * @param list<string> $translated The keys that were translated.
     */
    public function copyReferences(
        WP_Post $source,
        int $to,
        string $code,
        array $translated,
        bool $creating = true,
    ): void {
        $copied = CopiedMeta::keys($source->ID, $to, $code);
        $acf = [];

        foreach ($this->modes($source) as $field) {
            if ($field->mode === TranslationMode::Ignore || $field->mode->isOnce() && !$creating) {
                continue;
            }

            $acf[] = $field->key;

            // A translated key has its value already. A copied key is a key of a row, or Polylang copies it.
            $copy = $field->mode->translatesText() ? !in_array($field->key, $translated, true) : $field->row;

            if ($copy) {
                $this->copyValue($source->ID, $to, $field->key);
            }
        }

        foreach (array_unique([...$translated, ...$acf, ...$copied]) as $name) {
            $key = (string) $name;
            $reference = get_post_meta($source->ID, '_' . $key, true);

            if (is_string($reference) && str_starts_with($reference, 'field_')) {
                update_post_meta($to, '_' . $key, $reference);
            }
        }
    }


