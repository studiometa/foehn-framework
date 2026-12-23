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
        private ReferencedFields $referenced = new ReferencedFields(),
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
        $fields = [];

        foreach ($this->groups($post) as $group) {
            $fields = [...$fields, ...array_values($this->fields($group))];
        }

        $fields = [...$fields, ...$this->referenced->of($post->ID, array_column($fields, 'name'))];

        return $this->walk($post->ID, $fields, '', false, null);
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

            if ($field->container) {
                $this->copyLayoutMeta($source->ID, $to, $field->key);
            }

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

    /**
     * ACF Pro saves the disabled and the renamed layouts of a flexible content in `_<key>_layout_meta`.
     */
    private function copyLayoutMeta(int $from, int $to, string $key): void
    {
        $meta = get_post_meta($from, '_' . $key . '_layout_meta', true);

        if (is_array($meta)) {
            update_post_meta($to, '_' . $key . '_layout_meta', wp_slash($meta));

            return;
        }

        // @mago-expect analysis:possibly-invalid-argument
        delete_post_meta($to, '_' . $key . '_layout_meta');
    }

    private function copyValue(int $from, int $to, string $key): void
    {
        $value = get_post_meta($from, $key, true);

        if ($value === '' || $value === [] || $value === null) {
            // @mago-expect analysis:possibly-invalid-argument
            delete_post_meta($to, $key);

            return;
        }

        update_post_meta($to, $key, wp_slash($value));
    }

    /**
     * @param array<int, array<string, mixed>> $fields
     *
     * @return list<FieldMode>
     */
    private function walk(int $id, array $fields, string $prefix, bool $row, ?TranslationMode $implicit): array
    {
        $modes = [];

        foreach ($fields as $field) {
            $name = (string) ($field['name'] ?? '');

            if ($name === '') {
                continue;
            }

            $modes = [...$modes, ...$this->fieldModes($id, $field, $prefix . $name, $row, $implicit)];
        }

        return $modes;
    }

    /**
     * @param array<string, mixed> $field
     *
     * @return list<FieldMode>
     */
    private function fieldModes(int $id, array $field, string $key, bool $row, ?TranslationMode $implicit): array
    {
        /** @var array<int, array<string, mixed>> $children */
        $children = is_array($field['sub_fields'] ?? null) ? $field['sub_fields'] : [];
        $type = (string) ($field['type'] ?? '');
        $mode = TranslationMode::fromSetting($field['translation'] ?? null) ?? TranslationMode::fromWpmlPreference(
            $field['wpml_cf_preferences'] ?? null,
        );

        // A group has no value: its sub fields have the modes. ACF still needs the reference of the group
        // (`_<group>`) to read the group, so the group is a field that is copied (once, in a part that the translation owns).
        if ($type === 'group') {
            $inside = $this->walk($id, $children, $key . '_', $row, $mode ?? $implicit);
            $own =
                $mode === TranslationMode::Ignore || $inside === []
                    ? []
                    : [new FieldMode($key, OwnedModes::group($mode, $implicit), true, false, $row)];

            return [...$own, ...$inside];
        }

        // A field with no mode goes with what contains it: the structure of its row, or its group. It is copied, once
        // when the structure is copied once.
        $mode ??= $implicit;

        // The translation owns the text in the rows of a structure that it owns.
        $mode = OwnedModes::inRow($mode, $implicit, $row);

        $inside = match (true) {
            $mode === null => $implicit,
            $mode === TranslationMode::Ignore => null,
            default => $mode->isOnce() ? TranslationMode::CopyOnce : TranslationMode::Copy,
        };

        $own = $mode === null
            ? []
            : [
                new FieldMode(
                    $key,
                    $mode,
                    $type === 'link' ? ['title' => true] : true,
                    in_array($type, ['repeater', 'flexible_content'], true),
                    $row,
                ),
            ];

        return match ($type) {
            'repeater' => [...$own, ...$this->rows($id, $children, $key, $inside)],
            'flexible_content' => [...$own, ...$this->flexible($id, $field, $key, $inside)],
            default => $own,
        };
    }

    /**
     * @param array<int, array<string, mixed>> $children
     *
     * @return list<FieldMode>
     */
    private function rows(int $id, array $children, string $key, ?TranslationMode $implicit): array
    {
        $modes = [];

        for ($row = 0, $rows = (int) get_post_meta($id, $key, true); $row < $rows; $row++) {
            $modes = [...$modes, ...$this->walk($id, $children, $key . '_' . $row . '_', true, $implicit)];
        }

        return $modes;
    }

    /**
     * ACF Pro saves the layout name of each row in the meta of the field (`update_value` of the flexible content
     * field), and the sub fields in `<key>_<row>_<name>`. A repeater saves a row count instead.
     *
     * @param array<string, mixed> $field
     *
     * @return list<FieldMode>
     */
    private function flexible(int $id, array $field, string $key, ?TranslationMode $implicit): array
    {
        $rows = get_post_meta($id, $key, true);
        $layouts = [];

        foreach (is_array($field['layouts'] ?? null) ? $field['layouts'] : [] as $layout) {
            $layouts[(string) ($layout['name'] ?? '')] = is_array($layout['sub_fields'] ?? null)
                ? $layout['sub_fields']
                : [];
        }

        $modes = [];

        foreach (is_array($rows) ? array_values($rows) : [] as $row => $name) {
            /** @var array<int, array<string, mixed>> $children */
            $children = $layouts[(string) $name] ?? [];
            $modes = [...$modes, ...$this->walk($id, $children, $key . '_' . $row . '_', true, $implicit)];
        }

        return $modes;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function groups(WP_Post $post): array
    {
        // The post ID lets ACF read the template, the terms, the parent and the format of the post itself: a
        // field group placed by a rule that is not the post type is found with it.
        $filter = ['post_id' => $post->ID, 'post_type' => $post->post_type, 'post_status' => $post->post_status];
        $template = function_exists('get_page_template_slug') ? get_page_template_slug($post) : false;

        if (is_string($template) && $template !== '') {
            $filter['page_template'] = $template;
        }

        if ($this->groups !== null) {
            return ($this->groups)($filter);
        }

        // @mago-expect analysis:less-specific-return-statement
        return function_exists('acf_get_field_groups') ? acf_get_field_groups($filter) : [];
    }

    /**
     * @param array<string, mixed> $group
     *
     * @return array<int, array<string, mixed>>
     */
    private function fields(array $group): array
    {
        if ($this->fields !== null) {
            return ($this->fields)($group);
        }

        // @mago-expect analysis:less-specific-return-statement
        return function_exists('acf_get_fields') ? acf_get_fields($group) : [];
    }
}
