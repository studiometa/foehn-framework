<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Abilities;

use LogicException;

/**
 * A DTO property whose type has no JSON Schema.
 *
 * `mixed`, a missing type and `array` with no item type say nothing that an agent can
 * use. Føhn refuses them instead of guessing a schema: an ability with a vague schema
 * is worse than no ability, because an agent calls it with the wrong input.
 */
final class UnsupportedDtoType extends LogicException
{
    /**
     * @param string $where The property, as `Class::$name`, or the return type, as `Class::__invoke()`
     * @param string $what What is wrong, as the end of a sentence
     * @param string $fix The change that fixes it
     */
    public static function at(string $where, string $what, string $fix): self
    {
        return new self(sprintf('%s %s. %s', $where, $what, $fix));
    }
}
