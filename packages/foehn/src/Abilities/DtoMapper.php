<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Abilities;

use BackedEnum;
use InvalidArgumentException;
use JsonSerializable;
use ReflectionClass;
use ReflectionEnum;
use ReflectionEnumBackedCase;
use Studiometa\Foehn\Contracts\Arrayable;
use UnitEnum;

/**
 * Turns ability input into a DTO, and ability output into JSON values.
 *
 * WordPress validates the input against the schema of DtoSchema before the ability
 * runs, so the input has the right shape. This class only builds the objects: each
 * constructor parameter takes the value of the key with its name, or its default.
 */
final class DtoMapper
{
    /**
     * Build a DTO from the input of an ability.
     *
     * @template T of object
     * @param class-string<T> $class
     * @return T
     * @throws InvalidArgumentException When a required value is missing or has the wrong type
     */
    public static function hydrate(string $class, mixed $input): object
    {
        $data = self::toArray($input, $class);
        $reflection = new ReflectionClass($class);
        $arguments = [];

        foreach ($reflection->getConstructor()?->getParameters() ?? [] as $parameter) {
            $name = $parameter->getName();
            $given = array_key_exists($name, $data);

            if (!$given && !$parameter->isOptional()) {
                throw new InvalidArgumentException(sprintf(
                    'The input has no value for "%s", which is required.',
                    $name,
                ));
            }

            // A value the input does not give takes the default of the parameter.
            if ($given) {
                $arguments[$name] = self::value(DtoType::ofParameter($parameter), $data[$name], "{$class}::\${$name}");
            }
        }

        /** @var T */
        return $reflection->newInstanceArgs($arguments);
    }

    /**
     * Turn the output of an ability into values that JSON can hold.
     *
     * A backed enum gives its value, an Arrayable its toArray(), a JsonSerializable
     * its jsonSerialize(), and another object its public properties.
     */
    public static function extract(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(self::extract(...), $value);
        }

        return is_object($value) ? self::extractObject($value) : $value;
    }

    private static function extractObject(object $value): mixed
    {
        return match (true) {
            $value instanceof BackedEnum => $value->value,
            $value instanceof UnitEnum => $value->name,
            $value instanceof Arrayable => self::extract($value->toArray()),
            $value instanceof JsonSerializable => self::extract($value->jsonSerialize()),
            default => self::extract(get_object_vars($value)),
        };
    }

    private static function value(DtoType $type, mixed $value, string $where): mixed
    {
        if ($value === null) {
            if ($type->nullable) {
                return null;
            }

            throw new InvalidArgumentException(sprintf(
                'The input gives null for "%s", which is not nullable.',
                $where,
            ));
        }

        return match ($type->kind) {
            DtoType::STRING => is_scalar($value) ? (string) $value : self::wrongType($where, 'a string'),
            DtoType::INTEGER => is_numeric($value) ? (int) $value : self::wrongType($where, 'an integer'),
            DtoType::NUMBER => is_numeric($value) ? (float) $value : self::wrongType($where, 'a number'),
            DtoType::BOOLEAN => self::boolean($value, $where),
            DtoType::ENUM => self::enum($type, $value, $where),
            DtoType::OBJECT => self::hydrate($type->className(), $value),
            DtoType::LIST => array_values(self::values($type, $value, $where)),
            DtoType::MAP => self::values($type, $value, $where),
        };
    }

    /**
     * The items of a list or the values of a map, each converted to the item type.
     *
     * @return array<array-key, mixed>
     */
    private static function values(DtoType $type, mixed $value, string $where): array
    {
        $items = $type->items ?? new DtoType(DtoType::STRING);

        return array_map(
            static fn(mixed $item): mixed => self::value($items, $item, $where),
            self::toArray($value, $where),
        );
    }

    private static function enum(DtoType $type, mixed $value, string $where): BackedEnum
    {
        foreach (new ReflectionEnum($type->className())->getCases() as $case) {
            if (!$case instanceof ReflectionEnumBackedCase || (string) $case->getBackingValue() !== (string) $value) {
                continue;
            }

            /** @var BackedEnum */
            return $case->getValue();
        }

        throw new InvalidArgumentException(sprintf(
            'The input gives %s for "%s", which is not one of its values.',
            var_export($value, true),
            $where,
        ));
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function toArray(mixed $value, string $where): array
    {
        if ($value === null) {
            return [];
        }

        if (is_object($value)) {
            return get_object_vars($value);
        }

        return is_array($value) ? $value : self::wrongType($where, 'an object or an array');
    }

    /**
     * A boolean from the JSON body, or from the query string of a GET or DELETE run,
     * where `false` arrives as the string "false" or "0".
     */
    private static function boolean(mixed $value, string $where): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return match ($value) {
            'true', '1', 1 => true,
            'false', '0', '', 0 => false,
            default => self::wrongType($where, 'a boolean'),
        };
    }

    private static function wrongType(string $where, string $expected): never
    {
        throw new InvalidArgumentException(sprintf('The input for "%s" is not %s.', $where, $expected));
    }
}
