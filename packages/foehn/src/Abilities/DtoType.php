<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Abilities;

use LogicException;
use ReflectionClass;
use ReflectionEnum;
use ReflectionEnumBackedCase;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionType;

/**
 * The type of one DTO value, in the terms JSON Schema can describe.
 *
 * Read from the native type of a constructor parameter or a return type, and from the
 * docblock when the native type is `array`: `list<T>`, `T[]` and `array<int, T>` are
 * lists, `array<string, T>` is a map. Class names in a docblock resolve as PHP
 * resolves them: fully qualified, through the `use` imports of the file, or in the
 * namespace of the class.
 *
 * A type that JSON Schema cannot describe throws UnsupportedDtoType, with the
 * property and the fix.
 */
final readonly class DtoType
{
    public const string STRING = 'string';
    public const string INTEGER = 'integer';
    public const string NUMBER = 'number';
    public const string BOOLEAN = 'boolean';
    public const string ENUM = 'enum';
    public const string OBJECT = 'object';
    public const string LIST = 'list';
    public const string MAP = 'map';

    private const array SCALARS = [
        'string' => self::STRING,
        'non-empty-string' => self::STRING,
        'int' => self::INTEGER,
        'integer' => self::INTEGER,
        'positive-int' => self::INTEGER,
        'non-negative-int' => self::INTEGER,
        'float' => self::NUMBER,
        'bool' => self::BOOLEAN,
        'boolean' => self::BOOLEAN,
    ];

    private const array LISTS = ['list', 'non-empty-list'];

    private const array ARRAYS = ['array', 'non-empty-array'];

    /**
     * @param self::STRING|self::INTEGER|self::NUMBER|self::BOOLEAN|self::ENUM|self::OBJECT|self::LIST|self::MAP $kind
     * @param class-string|null $class The DTO class of an object, the enum class of an enum
     * @param self|null $items The type of the items of a list or the values of a map
     */
    public function __construct(
        public string $kind,
        public bool $nullable = false,
        public ?string $class = null,
        public ?self $items = null,
    ) {}

    /**
     * The type of a constructor parameter of a DTO.
     */
    public static function ofParameter(ReflectionParameter $parameter): self
    {
        $class = $parameter->getDeclaringClass();
        $where = sprintf('%s::$%s', $class?->getName() ?? '', $parameter->getName());

        return self::ofNative(
            $parameter->getType(),
            $where,
            $class,
            Docblock::parameterType($parameter),
            sprintf(
                'Add `@var list<string>` to the property, or `@param list<string> $%s` to the constructor, with the type of the items.',
                $parameter->getName(),
            ),
        );
    }

    /**
     * The return type of a method, or null when it declares none that JSON Schema can use.
     *
     * No return type, `mixed`, `void` and `null` give no output schema: the output
     * schema is optional, and WordPress then does not check the output.
     */
    public static function ofReturn(ReflectionMethod $method): ?self
    {
        $type = $method->getReturnType();

        if (
            $type === null
            || $type instanceof ReflectionNamedType
            && in_array($type->getName(), ['mixed', 'void', 'null', 'never'], true)
        ) {
            return null;
        }

        $where = sprintf('%s::%s()', $method->getDeclaringClass()->getName(), $method->getName());
        $documented = Docblock::tagType((string) $method->getDocComment(), '@return');

        return self::ofNative(
            $type,
            $where,
            $method->getDeclaringClass(),
            $documented,
            'Add `@return list<string>` to the method, with the type of the items.',
        );
    }

    /**
     * Read a native type, and its docblock when the native type is `array`.
     *
     * @param ReflectionClass<object>|null $context
     */
    private static function ofNative(
        ?ReflectionType $type,
        string $where,
        ?ReflectionClass $context,
        ?string $documented,
        string $arrayFix,
    ): self {
        if ($type === null) {
            throw UnsupportedDtoType::at($where, 'has no type', 'Give it a type: JSON Schema needs one.');
        }

        if (!$type instanceof ReflectionNamedType) {
            throw UnsupportedDtoType::at(
                $where,
                sprintf('is `%s`, a union or intersection type', (string) $type),
                'Give it one type, or one type and null.',
            );
        }

        $name = $type->getName();
        $nullable = $type->allowsNull();

        if ($name === 'mixed') {
            throw UnsupportedDtoType::at(
                $where,
                'is `mixed`, which has no JSON Schema',
                'Give it a type, for example `string`, `int` or a DTO class.',
            );
        }

        if ($name === 'array' || $name === 'iterable') {
            if ($documented === null) {
                throw UnsupportedDtoType::at($where, "is `{$name}` with no item type", $arrayFix);
            }

            $parsed = self::parse($documented, $where, $context);

            if ($parsed->kind !== self::LIST && $parsed->kind !== self::MAP) {
                throw UnsupportedDtoType::at(
                    $where,
                    sprintf('is `%s`, but its docblock gives `%s`, which is not an array', $name, $documented),
                    $arrayFix,
                );
            }

            return $parsed->withNullable($nullable || $parsed->nullable);
        }

        if ($type->isBuiltin()) {
            return self::named($name, $where, $context)->withNullable($nullable);
        }

        return self::ofClass($name, $where)->withNullable($nullable);
    }

    /**
     * Parse a docblock type: `list<int>`, `?string`, `array<string, Foo>|null`, `Foo[]`.
     *
     * @param ReflectionClass<object>|null $context
     */
    private static function parse(string $type, string $where, ?ReflectionClass $context): self
    {
        $type = trim($type);
        $nullable = false;

        if (str_starts_with($type, '?')) {
            $nullable = true;
            $type = substr($type, 1);
        }

        $parts = array_values(array_filter(Docblock::split($type, '|'), static function (string $part) use (
            &$nullable,
        ): bool {
            if (strtolower(trim($part)) === 'null') {
                $nullable = true;

                return false;
            }

            return true;
        }));

        if (count($parts) !== 1) {
            throw UnsupportedDtoType::at(
                $where,
                sprintf('has the docblock type `%s`, a union', $type),
                'Give it one type, or one type and null.',
            );
        }

        $type = trim($parts[0]);

        if (str_ends_with($type, '[]')) {
            return new self(self::LIST, $nullable, items: self::parse(substr($type, 0, -2), $where, $context));
        }

        if (preg_match('/^([\w\\\\-]+)\s*<(.+)>$/s', $type, $match) === 1) {
            return self::generic(strtolower($match[1]), Docblock::split($match[2], ','), $type, $where, $context)
                ->withNullable($nullable);
        }

        return self::named($type, $where, $context)->withNullable($nullable);
    }

    /**
     * A generic array type: `list<T>`, `array<T>`, `array<int, T>` or `array<string, T>`.
     *
     * @param list<string> $arguments
     * @param ReflectionClass<object>|null $context
     */
    private static function generic(
        string $base,
        array $arguments,
        string $type,
        string $where,
        ?ReflectionClass $context,
    ): self {
        $isList = in_array($base, self::LISTS, true);
        $isArray = in_array($base, self::ARRAYS, true);

        if ($isList && count($arguments) === 1 || $isArray && count($arguments) === 1) {
            return new self(self::LIST, items: self::parse($arguments[0], $where, $context));
        }

        if ($isArray && count($arguments) === 2) {
            $key = strtolower(trim($arguments[0]));
            $items = self::parse($arguments[1], $where, $context);

            return match ($key) {
                'int', 'positive-int', 'non-negative-int' => new self(self::LIST, items: $items),
                'string', 'non-empty-string' => new self(self::MAP, items: $items),
                default => throw UnsupportedDtoType::at(
                    $where,
                    sprintf('has the docblock type `%s`, whose keys are `%s`', $type, $key),
                    'Use `int` keys for a list or `string` keys for a map.',
                ),
            };
        }

        throw UnsupportedDtoType::at(
            $where,
            sprintf('has the docblock type `%s`, which has no JSON Schema', $type),
            'Use `list<T>`, `array<int, T>` or `array<string, T>`.',
        );
    }

    /**
     * A type with no parameters: a scalar or a class.
     *
     * @param ReflectionClass<object>|null $context
     */
    private static function named(string $name, string $where, ?ReflectionClass $context): self
    {
        $scalar = self::SCALARS[strtolower($name)] ?? null;

        if ($scalar !== null) {
            return new self($scalar);
        }

        if (in_array(strtolower($name), ['true', 'false'], true)) {
            return new self(self::BOOLEAN);
        }

        if (in_array(strtolower($name), [...self::LISTS, ...self::ARRAYS, 'iterable', 'mixed', 'object'], true)) {
            throw UnsupportedDtoType::at(
                $where,
                sprintf('has the type `%s`, which says nothing about its contents', $name),
                'Give it a precise type, for example `list<string>` or a DTO class.',
            );
        }

        if (in_array(strtolower($name), ['null', 'void', 'callable', 'resource', 'self', 'static'], true)) {
            throw UnsupportedDtoType::at(
                $where,
                sprintf('has the type `%s`, which has no JSON Schema', $name),
                'Give it a scalar type, a backed enum or a DTO class.',
            );
        }

        return self::ofClass(Docblock::resolveClass($name, $context), $where);
    }

    /**
     * A class type: a backed enum, or a DTO described by its own constructor.
     */
    private static function ofClass(string $class, string $where): self
    {
        if (enum_exists($class)) {
            if (!new ReflectionEnum($class)->isBacked()) {
                throw UnsupportedDtoType::at(
                    $where,
                    sprintf('is the enum `%s`, which has no values', $class),
                    'Make it a backed enum: `enum Status: string`.',
                );
            }

            return new self(self::ENUM, class: $class);
        }

        if (!class_exists($class)) {
            throw UnsupportedDtoType::at(
                $where,
                sprintf('has the type `%s`, which is not a class', $class),
                'Import the class with `use`, or write its fully qualified name.',
            );
        }

        return new self(self::OBJECT, class: $class);
    }

    /**
     * The class of an object or an enum.
     *
     * @return class-string
     */
    public function className(): string
    {
        if ($this->class === null) {
            throw new LogicException(sprintf('A DTO type of kind "%s" has no class.', $this->kind));
        }

        return $this->class;
    }

    private function withNullable(bool $nullable): self
    {
        return new self($this->kind, $nullable, $this->class, $this->items);
    }

    /**
     * The values of a backed enum, in the order of its cases.
     *
     * @return list<int|string>
     */
    public function enumValues(): array
    {
        $values = [];

        foreach (new ReflectionEnum($this->className())->getCases() as $case) {
            if (!$case instanceof ReflectionEnumBackedCase) {
                continue;
            }

            $values[] = $case->getBackingValue();
        }

        return $values;
    }

    /**
     * The JSON type of the values of a backed enum.
     */
    public function enumType(): string
    {
        $backing = new ReflectionEnum($this->className())->getBackingType();

        return $backing !== null && $backing->getName() === 'int' ? self::INTEGER : self::STRING;
    }
}
