<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Wpml;

use Closure;
use Studiometa\Foehn\Translate\Content\OwnedModes;
use Studiometa\Foehn\Translations\TranslationMode;
use Throwable;

/**
 * The declarations of the ACF field groups that discovery found.
 *
 * The field groups are read from the classes, with their `fields()` method, so the ACF plugin does not have to be
 * active. A field has its mode in its `translation` setting, or in the `translation` of the `#[AsAcfFieldGroup]`.
 * A group field has no value: its mode is the default of its sub fields.
 */
final class AcfDeclarations
{
    /** The field types that store nothing. */
    private const array WITHOUT_VALUE = ['tab', 'message', 'accordion'];

    /** The location rules of a field group on a post. */
    private const array POST_PARAMS = [
        'post_type',
        'post',
        'post_status',
        'post_format',
        'post_category',
        'post_taxonomy',
        'page',
        'page_type',
        'page_parent',
        'page_template',
        'attachment',
    ];

    /** @var list<string> */
    private array $warnings = [];

    /**
     * What went wrong while the field groups were read.
     *
     * @return list<string>
     */
    public function warnings(): array
    {
        return $this->warnings;
    }

    /**
     * @param list<array<string, mixed>> $items The items of the discovery of the field groups.
     *
     * @return list<Declaration>
     */
    public function read(array $items): array
    {
        $declarations = [];

        foreach ($items as $item) {
            $attribute = $item['attribute'] ?? null;
            $class = $item['className'] ?? null;

            if (!is_object($attribute) || !is_string($class) || !method_exists($class, 'fields')) {
                continue;
            }

            $properties = get_object_vars($attribute);
            $location = $properties['location'] ?? [];
            $objectType = self::objectType(is_array($location) ? $location : []);

            // A field group of an options page, of a block or of a user has no post meta or term meta.
            if ($objectType === null) {
                continue;
            }

            try {
                $builder = $class::fields();
                $config = is_object($builder) && method_exists($builder, 'build') ? (array) $builder->build() : [];
            } catch (Throwable $exception) {
                $this->warnings[] = sprintf(
                    'The ACF fields of %s cannot be read: %s',
                    $class,
                    $exception->getMessage(),
                );

                continue;
            }

            $default = TranslationMode::fromSetting($properties['translation'] ?? null);
            $fields = is_array($config['fields'] ?? null) ? $config['fields'] : [];

            /** @var array<array-key, mixed> $fields */
            $declarations = [
                ...$declarations,
                ...$this->walk($fields, $objectType, '', false, $default, 'ACF field group ' . $class),
            ];
        }

        return $declarations;
    }

    /**
     * The declarations of the field groups that the ACF registry has, with their fields: the groups that classes
     * declare, the groups that the editor of ACF saves, and the groups that a plugin or a theme registers in code.
     *
     * @param list<array<string, mixed>> $groups The result of `acf_get_field_groups()`.
     * @param Closure(array<string, mixed>): array<array-key, mixed> $fields `acf_get_fields()`.
     *
     * @return list<Declaration>
     */
    public function readRegistry(array $groups, Closure $fields): array
    {
        $declarations = [];

        foreach ($groups as $group) {
            $location = $group['location'] ?? [];
            $objectType = self::objectType(is_array($location) ? $location : []);

            if ($objectType === null) {
                continue;
            }

            $name = (string) ($group['title'] ?? $group['key'] ?? '');
            $default = TranslationMode::fromSetting($group['translation'] ?? null);

            $list = $fields($group);
            $declarations = [
                ...$declarations,
                ...$this->walk($list, $objectType, '', false, $default, 'ACF field group "' . $name . '"'),
            ];
        }

        return $declarations;
    }

    /**
     * @param array<array-key, mixed> $fields
     * @param 'post'|'term' $objectType
     *
     * @return list<Declaration>
     */
    private function walk(
        array $fields,
        string $objectType,
        string $prefix,
        bool $row,
        ?TranslationMode $inherit,
        string $source,
    ): array {
        $declarations = [];

        foreach ($fields as $field) {
            $name = is_array($field) ? (string) ($field['name'] ?? '') : '';
            $type = is_array($field) ? (string) ($field['type'] ?? '') : '';

            if (!is_array($field) || $name === '' || in_array($type, self::WITHOUT_VALUE, true)) {
                continue;
            }

            /** @var array<string, mixed> $field */
            $mode =
                TranslationMode::fromSetting($field['translation'] ?? null)
                ?? TranslationMode::fromWpmlPreference($field['wpml_cf_preferences'] ?? null)
                ?? $inherit;
            $key = $prefix . $name;
            $children = is_array($field['sub_fields'] ?? null) ? $field['sub_fields'] : [];

            // A group has no value: its mode is the default of its sub fields.
            if ($type === 'group') {
                $declarations = [
                    ...$declarations,
                    ...$this->walk($children, $objectType, $key . '_', $row, $mode, $source),
                ];

                continue;
            }

            // The translation owns the text in the rows of a structure that it owns, as the runtime walker does.
            $mode = OwnedModes::inRow($mode, $inherit, $row);
            $container = in_array($type, ['repeater', 'flexible_content'], true);
            // The rows of a structure that the translation owns are owned too. The rows of another structure keep what
            // the structure inherits.
            $inside = $mode?->isOnce() === true ? TranslationMode::CopyOnce : $inherit;
            $declarations[] = new Declaration(
                key: $key,
                objectType: $objectType,
                mode: $mode,
                type: $type,
                source: sprintf('%s, field "%s"', $source, $key),
                texts: $type === 'link' ? ['title'] : [],
                container: $container,
            );

            if ($type === 'repeater') {
                $declarations = [
                    ...$declarations,
                    ...$this->walk($children, $objectType, $key . '_*_', true, $inside, $source),
                ];
            }

            if ($type === 'flexible_content') {
                foreach (is_array($field['layouts'] ?? null) ? $field['layouts'] : [] as $layout) {
                    $sub = is_array($layout) && is_array($layout['sub_fields'] ?? null) ? $layout['sub_fields'] : [];
                    $declarations = [
                        ...$declarations,
                        ...$this->walk($sub, $objectType, $key . '_*_', true, $inside, $source),
                    ];
                }
            }
        }

        return $declarations;
    }

    /**
     * Whether the field group is on posts, on terms, or on neither.
     *
     * @param array<array-key, mixed> $location
     *
     * @return 'post'|'term'|null
     */
    private static function objectType(array $location): ?string
    {
        $params = [];

        foreach ($location as $param => $rules) {
            if (is_string($param)) {
                $params[] = $param;

                continue;
            }

            foreach (is_array($rules) ? $rules : [] as $rule) {
                $params[] = is_array($rule) ? (string) ($rule['param'] ?? '') : '';
            }
        }

        return match (true) {
            in_array('taxonomy', $params, true) => 'term',
            array_intersect($params, self::POST_PARAMS) !== [] => 'post',
            default => null,
        };
    }
}
