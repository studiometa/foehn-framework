<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Abilities;

use ReflectionClass;
use ReflectionParameter;

/**
 * What a DTO docblock says: the type of a tag, a summary, the text of a `@param`, and
 * the class a short name refers to.
 *
 * Only what DtoType and DtoSchema read. It is not a docblock parser: a tag is read
 * as `@tag type $variable text`, on one line.
 */
final class Docblock
{
    /**
     * The docblock type of a constructor parameter: `@var` on its promoted property,
     * else `@param` on the constructor.
     */
    public static function parameterType(ReflectionParameter $parameter): ?string
    {
        $property = self::promotedProperty($parameter);

        if ($property !== null) {
            $type = self::tagType($property, '@var');

            if ($type !== null) {
                return $type;
            }
        }

        return self::tagType(
            (string) $parameter->getDeclaringFunction()->getDocComment(),
            '@param',
            '$' . $parameter->getName(),
        );
    }

    /**
     * The description of a constructor parameter: the summary of its promoted
     * property, else the text of its `@param` tag.
     */
    public static function parameterDescription(ReflectionParameter $parameter): ?string
    {
        $summary = self::summary(self::promotedProperty($parameter) ?? '');

        if ($summary !== null) {
            return $summary;
        }

        $docblock = (string) $parameter->getDeclaringFunction()->getDocComment();
        $pattern = '/@param\s+\S.*?\$' . preg_quote($parameter->getName(), '/') . '\b[ \t]*([^\n]*)/';

        if (preg_match($pattern, $docblock, $match) !== 1) {
            return null;
        }

        $text = trim(rtrim(trim($match[1]), '*/'));

        return $text === '' ? null : $text;
    }

    /**
     * The type that follows a tag in a docblock, read to the end of its brackets.
     *
     * @param string|null $variable For `@param`, the variable the tag must name
     */
    public static function tagType(string $docblock, string $tag, ?string $variable = null): ?string
    {
        $offset = 0;

        while (($position = strpos($docblock, $tag, $offset)) !== false) {
            $offset = $position + strlen($tag);
            $rest = ltrim(substr($docblock, $offset));
            $type = self::readType($rest);

            if ($type === '') {
                continue;
            }

            if ($variable === null) {
                return $type;
            }

            $after = substr($rest, strlen($type));

            if (preg_match('/^\s*(?:\.\.\.)?' . preg_quote($variable, '/') . '\b/', $after) === 1) {
                return $type;
            }
        }

        return null;
    }

    /**
     * Split a type on a separator that is not inside brackets.
     *
     * @return list<string>
     */
    public static function split(string $type, string $separator): array
    {
        $parts = [];
        $depth = 0;
        $current = '';

        foreach (str_split($type) as $char) {
            $depth += self::depthChange($char);

            if ($depth === 0 && $char === $separator) {
                $parts[] = trim($current);
                $current = '';

                continue;
            }

            $current .= $char;
        }

        $parts[] = trim($current);

        return $parts;
    }

    /**
     * Resolve a class name of a docblock as PHP resolves it in the file of a class:
     * fully qualified, through a `use` import, or in the namespace of the class.
     *
     * @param ReflectionClass<object>|null $context
     */
    public static function resolveClass(string $name, ?ReflectionClass $context): string
    {
        if (str_starts_with($name, '\\') || $context === null) {
            return ltrim($name, '\\');
        }

        $segments = explode('\\', $name);
        $imports = self::imports($context);
        $alias = strtolower($segments[0]);

        if (array_key_exists($alias, $imports)) {
            $segments[0] = $imports[$alias];

            return implode('\\', $segments);
        }

        $namespace = $context->getNamespaceName();

        return $namespace === '' ? $name : $namespace . '\\' . $name;
    }

    /**
     * The text of a docblock before its first tag, on one line.
     */
    private static function summary(string $docblock): ?string
    {
        $lines = [];

        foreach (preg_split('/\R/', $docblock) ?: [] as $line) {
            $line = trim((string) preg_replace('#^\s*(/\*\*|\*/|\*)#', '', $line));
            $line = trim((string) preg_replace('#\*/$#', '', $line));

            if (str_starts_with($line, '@')) {
                break;
            }

            if ($line !== '') {
                $lines[] = $line;
            }
        }

        return $lines === [] ? null : implode(' ', $lines);
    }

    /**
     * The docblock of the property a constructor parameter promotes, or null.
     */
    private static function promotedProperty(ReflectionParameter $parameter): ?string
    {
        $class = $parameter->getDeclaringClass();

        if (!$parameter->isPromoted() || $class === null || !$class->hasProperty($parameter->getName())) {
            return null;
        }

        return (string) $class->getProperty($parameter->getName())->getDocComment();
    }

    /**
     * The type at the start of a string: up to the first space outside brackets.
     */
    private static function readType(string $text): string
    {
        $depth = 0;

        foreach (str_split($text) as $index => $char) {
            $depth += self::depthChange($char);

            if ($depth === 0 && ctype_space($char)) {
                return substr($text, 0, $index);
            }
        }

        return $text;
    }

    private static function depthChange(string $char): int
    {
        return match ($char) {
            '<', '{', '(' => 1,
            '>', '}', ')' => -1,
            default => 0,
        };
    }

    /**
     * The class imports of the file of a class: lowercase alias => class name.
     *
     * @param ReflectionClass<object> $class
     * @return array<string, string>
     */
    private static function imports(ReflectionClass $class): array
    {
        $file = $class->getFileName();

        if ($file === false || !is_file($file)) {
            return [];
        }

        preg_match_all('/^use\s+(?!function\s|const\s)([^;]+);/m', (string) file_get_contents($file), $matches);
        $imports = [];

        foreach ($matches[1] as $statement) {
            $statement = trim($statement);
            $prefix = '';
            $members = $statement;

            // A group: use App\Data\{Foo, Bar as Baz};
            if (preg_match('/^([\w\\\\]+)\\\\\{(.+)\}$/s', $statement, $group) === 1) {
                $prefix = $group[1] . '\\';
                $members = $group[2];
            }

            foreach (explode(',', $members) as $member) {
                if (preg_match('/^\\\\?([\w\\\\]+)(?:\s+as\s+(\w+))?$/i', $prefix . trim($member), $match) !== 1) {
                    continue;
                }

                $alias = $match[2] ?? '';
                $alias = $alias !== '' ? $alias : substr((string) strrchr('\\' . $match[1], '\\'), 1);
                $imports[strtolower($alias)] = $match[1];
            }
        }

        return $imports;
    }
}
