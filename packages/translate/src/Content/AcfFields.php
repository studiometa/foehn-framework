<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Content;

use Closure;
use Studiometa\Foehn\Attributes\AsFilter;
use WP_Post;

/**
 * The ACF fields that the project marks "translate", as meta keys.
 *
 * ACF has no translation setting of its own. WPML gives each field the key `wpml_cf_preferences`: 0 ignores the
 * field, 1 copies it, 2 translates it and 3 copies it once. Føhn reads that key when ACF is active, so a project
 * that uses it needs no `wpml-config.xml` entry for these fields.
 *
 * A field and its meta key do not have the same name when the field is in a group, a repeater or a flexible
 * content: ACF stores a row as `<name>_<row>_<sub name>`, and a group sub field as `<group>_<sub name>`.
 */
final readonly class AcfFields
{
    private const int TRANSLATE = 2;

    /**
     * @param Closure(array<string, mixed>): array<int, array<string, mixed>>|null $groups `acf_get_field_groups()`.
     * @param Closure(array<string, mixed>): array<int, array<string, mixed>>|null $fields `acf_get_fields()`.
     */
    public function __construct(
        private ?Closure $groups = null,
        private ?Closure $fields = null,
    ) {}

    /**
     * The meta keys of the fields to translate, as the post stores them.
     *
     * @return list<string>
     */
    public function keys(WP_Post $post): array
    {
        $keys = [];

        foreach ($this->groups($post) as $group) {
            $keys = [...$keys, ...$this->walk($post->ID, $this->fields($group), '')];
        }

        return array_values(array_unique($keys));
    }

    /**
     * Keep the translated fields out of the meta that Polylang synchronizes, so that a translation never
     * overwrites its source.
     *
     * @param array<array-key, string> $keys
     *
     * @return list<string>
     */
    #[AsFilter('pll_copy_post_metas', priority: 30, acceptedArgs: 3)]
    public function excludeFromSync(array $keys, bool $sync = false, int $from = 0): array
    {
        $post = $sync && $from > 0 ? get_post($from) : null;

        return $post === null ? array_values($keys) : array_values(array_diff($keys, $this->keys($post)));
    }

    /**
     * @param array<int, array<string, mixed>> $fields
     *
     * @return list<string>
     */
    private function walk(int $id, array $fields, string $prefix): array
    {
        $keys = [];

        foreach ($fields as $field) {
            $name = (string) ($field['name'] ?? '');

            if ($name === '') {
                continue;
            }

            $keys = [...$keys, ...$this->fieldKeys($id, $field, $prefix . $name)];
        }

        return $keys;
    }

    /**
     * @param array<string, mixed> $field
     *
     * @return list<string>
     */
    private function fieldKeys(int $id, array $field, string $key): array
    {
        /** @var array<int, array<string, mixed>> $children */
        $children = is_array($field['sub_fields'] ?? null) ? $field['sub_fields'] : [];

        return match ((string) ($field['type'] ?? '')) {
            'group' => $this->walk($id, $children, $key . '_'),
            'repeater' => $this->rows($id, $children, $key),
            'flexible_content' => $this->flexible($id, $field, $key),
            default => (int) ($field['wpml_cf_preferences'] ?? 0) === self::TRANSLATE ? [$key] : [],
        };
    }

    /**
     * @param array<int, array<string, mixed>> $children
     *
     * @return list<string>
     */
    private function rows(int $id, array $children, string $key): array
    {
        $keys = [];

        for ($row = 0, $rows = (int) get_post_meta($id, $key, true); $row < $rows; $row++) {
            $keys = [...$keys, ...$this->walk($id, $children, $key . '_' . $row . '_')];
        }

        return $keys;
    }

    /**
     * ACF Pro saves the layout name of each row in the meta of the field (`update_value` of the flexible content
     * field), and the sub fields in `<key>_<row>_<name>`. A repeater saves a row count instead.
     *
     * @param array<string, mixed> $field
     *
     * @return list<string>
     */
    private function flexible(int $id, array $field, string $key): array
    {
        $rows = get_post_meta($id, $key, true);
        $layouts = [];

        foreach (is_array($field['layouts'] ?? null) ? $field['layouts'] : [] as $layout) {
            $layouts[(string) ($layout['name'] ?? '')] = is_array($layout['sub_fields'] ?? null)
                ? $layout['sub_fields']
                : [];
        }

        $keys = [];

        foreach (is_array($rows) ? array_values($rows) : [] as $row => $name) {
            /** @var array<int, array<string, mixed>> $children */
            $children = $layouts[(string) $name] ?? [];
            $keys = [...$keys, ...$this->walk($id, $children, $key . '_' . $row . '_')];
        }

        return $keys;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function groups(WP_Post $post): array
    {
        $filter = ['post_type' => $post->post_type];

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
