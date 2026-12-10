<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Hooks;

use InvalidArgumentException;

/**
 * Checks the options of the built-in hooks, so that a wrong value in
 * `foehn.config.php` stops the boot with a clear message.
 *
 * @internal
 */
final class HookOptions
{
    /**
     * Refuse a value that is not a list of non-empty strings.
     *
     * @param array<array-key, mixed> $values
     * @return list<string>
     */
    public static function stringList(array $values, string $class, string $option): array
    {
        if (!array_is_list($values)) {
            throw new InvalidArgumentException(sprintf('%s: `%s` must be a list of strings.', $class, $option));
        }

        foreach ($values as $index => $value) {
            if (!is_string($value) || trim($value) === '') {
                throw new InvalidArgumentException(sprintf(
                    '%s: `%s[%d]` must be a non-empty string, %s given.',
                    $class,
                    $option,
                    $index,
                    get_debug_type($value),
                ));
            }
        }

        return $values;
    }
}
