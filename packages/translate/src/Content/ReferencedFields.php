<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Content;

use Closure;

/**
 * The fields that a post has a value of, but that no field group of the post gives: the rules of their group do not
 * match the post anymore, for example because the post has no term of the rule. A theme still reads them, through the
 * reference (`_<name>`) that ACF saved with the value, so their text is translated too.
 */
final readonly class ReferencedFields
{
    /**
     * @param Closure(string): (array<string, mixed>|null)|null $field The field of a field group, by its key. Null for
     *        a sub field and for an unknown key.
     */
    public function __construct(
        private ?Closure $field = null,
    ) {}

    /**
     * @param array<array-key, mixed> $known The names that the field groups of the post give.
     *
     * @return list<array<string, mixed>>
     */
    public function of(int $id, array $known): array
    {
        $meta = get_post_meta($id);
        $fields = [];

        foreach (is_array($meta) ? array_keys($meta) : [] as $name) {
            $name = (string) $name;

            if (str_starts_with($name, '_') || in_array($name, $known, true)) {
                continue;
            }

            $reference = get_post_meta($id, '_' . $name, true);

            if (!is_string($reference) || !str_starts_with($reference, 'field_')) {
                continue;
            }

            $field = $this->field($reference);

            // The name differs for a sub field: ACF stores it with the names of what contains it.
            if ($field !== null && ($field['name'] ?? null) === $name) {
                $fields[] = $field;
            }
        }

        return $fields;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function field(string $key): ?array
    {
        if ($this->field !== null) {
            return ($this->field)($key);
        }

        if (!function_exists('acf_get_field') || !function_exists('acf_get_field_group')) {
            return null;
        }

        $field = acf_get_field($key);

        if (!is_array($field)) {
            return null;
        }

        // The parent of a sub field is a field, not a field group.
        $parent = $field['parent'] ?? null;

        if (!(is_int($parent) || is_string($parent)) || !acf_get_field_group($parent)) {
            return null;
        }

        /** @var array<string, mixed> $field */
        return $field;
    }
}
