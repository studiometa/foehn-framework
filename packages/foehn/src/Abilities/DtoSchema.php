<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Abilities;

use BackedEnum;
use ReflectionClass;

/**
 * The JSON Schema of a DTO, from its typed constructor.
 *
 * Each constructor parameter is a property of the object schema. A parameter with no
 * default is required. A default goes in `default`. The docblock summary of a
 * promoted property, or the text of its `@param` tag, is its `description`.
 *
 * | PHP                    | JSON Schema                                     |
 * | ---------------------- | ----------------------------------------------- |
 * | `string`               | `{"type": "string"}`                            |
 * | `int`, `float`         | `{"type": "integer"}`, `{"type": "number"}`     |
 * | `bool`                 | `{"type": "boolean"}`                           |
 * | `?T`                   | `{"type": ["…", "null"]}`                       |
 * | `list<T>`              | `{"type": "array", "items": …}`                 |
 * | `array<string, T>`     | `{"type": "object", "additionalProperties": …}` |
 * | backed enum            | `{"type": "string", "enum": [...]}`             |
 * | DTO class              | `{"type": "object", "properties": …}`           |
 *
 * WordPress validates the input against a subset of JSON Schema draft 4, the one of
 * the REST API. The schema keeps to that subset.
 */
final class DtoSchema
{
    /**
     * The object schema of a DTO class.
     *
     * @param class-string $class
     * @return array<string, mixed>
     * @throws UnsupportedDtoType When a property has a type with no JSON Schema
     */
    public static function ofClass(string $class): array
    {
        return self::object($class, []);
    }

    /**
     * The schema of a type.
     *
     * @return array<string, mixed>
     * @throws UnsupportedDtoType When a property has a type with no JSON Schema
     */
    public static function ofType(DtoType $type): array
    {
        return self::type($type, []);
    }

    /**
     * @param class-string $class
     * @param list<string> $parents The DTO classes that contain this one, to refuse a cycle
     * @return array<string, mixed>
     */
    private static function object(string $class, array $parents): array
    {
        if (in_array($class, $parents, true)) {
            throw UnsupportedDtoType::at(
                $class,
                sprintf('contains itself, through %s', implode(' → ', [...$parents, $class])),
                'Break the cycle: JSON Schema of a DTO cannot refer to the DTO.',
            );
        }

        $parents[] = $class;
        $schema = ['type' => 'object'];
        $properties = [];
        $required = [];

        foreach (new ReflectionClass($class)->getConstructor()?->getParameters() ?? [] as $parameter) {
            $property = self::type(DtoType::ofParameter($parameter), $parents);
            $description = Docblock::parameterDescription($parameter);

            if ($description !== null) {
                $property = ['description' => $description, ...$property];
            }

            if ($parameter->isDefaultValueAvailable()) {
                $default = self::exportable($parameter->getDefaultValue());

                if ($default !== null || $parameter->getDefaultValue() === null) {
                    $property['default'] = $default;
                }
            }

            if (!$parameter->isDefaultValueAvailable()) {
                $required[] = $parameter->getName();
            }

            $properties[$parameter->getName()] = $property;
        }

        if ($properties !== []) {
            $schema['properties'] = $properties;
        }

        if ($required !== []) {
            $schema['required'] = $required;
        }

        $schema['additionalProperties'] = false;

        return $schema;
    }

    /**
     * @param list<string> $parents
     * @return array<string, mixed>
     */
    private static function type(DtoType $type, array $parents): array
    {
        $schema = match ($type->kind) {
            DtoType::ENUM => ['type' => $type->enumType(), 'enum' => $type->enumValues()],
            DtoType::OBJECT => self::object($type->className(), $parents),
            DtoType::LIST => ['type' => 'array', 'items' => self::type(self::items($type), $parents)],
            DtoType::MAP => ['type' => 'object', 'additionalProperties' => self::type(self::items($type), $parents)],
            default => ['type' => $type->kind],
        };

        if (!$type->nullable) {
            return $schema;
        }

        $schema['type'] = [$schema['type'], 'null'];

        if (array_key_exists('enum', $schema)) {
            /** @var list<int|string> $values */
            $values = $schema['enum'];
            $schema['enum'] = [...$values, null];
        }

        return $schema;
    }

    private static function items(DtoType $type): DtoType
    {
        return $type->items ?? new DtoType(DtoType::STRING);
    }

    /**
     * A default value as JSON: the value of an enum case, and null for an object.
     */
    private static function exportable(mixed $value): mixed
    {
        if ($value instanceof BackedEnum) {
            return $value->value;
        }

        if (is_array($value)) {
            return array_map(self::exportable(...), $value);
        }

        return is_object($value) ? null : $value;
    }
}
