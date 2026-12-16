<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Tests\Support;

use ArrayAccess;
use WP_Error;

/**
 * The options of Polylang, in memory: read as an array, written with get(), set() and save().
 *
 * @implements ArrayAccess<string, mixed>
 */
final class FakePolylangOptions implements ArrayAccess
{
    public int $saved = 0;

    /**
     * @param array<string, mixed> $values
     */
    public function __construct(
        public array $values = [],
    ) {}

    public function offsetExists(mixed $offset): bool
    {
        return isset($this->values[$offset]);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->values[$offset] ?? null;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        $this->values[$offset] = $value;
    }

    public function offsetUnset(mixed $offset): void
    {
        unset($this->values[$offset]);
    }

    public function get(string $key): mixed
    {
        return $this->values[$key] ?? null;
    }

    public function set(string $key, mixed $value): WP_Error
    {
        $this->values[$key] = $value;

        return new WP_Error();
    }

    public function save(): bool
    {
        $this->saved++;

        return true;
    }
}
