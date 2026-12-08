# HasToArray

Reflection-based `toArray()` trait for DTOs implementing `Arrayable`.

## Signature

```php
<?php

namespace Studiometa\Foehn\Concerns;

trait HasToArray
{
    public function toArray(): array;
    protected function propertyToKey(string $name): string;
}
```

## Behavior

1. Reads all **public instance properties** via reflection
2. Converts **camelCase** names to **snake_case** keys (e.g., `backgroundImage` → `background_image`)
3. Calls `toArray()` on each property that is an `Arrayable`. A nested DTO that also uses `HasToArray` converts its own properties in the same way.
4. Calls `toArray()` on each `Arrayable` item of an array property. This goes one level deep only: an `Arrayable` in an array inside the array stays an object.
5. Skips uninitialized and static properties

## Customization

Override `propertyToKey()` to change the key mapping:

```php
final readonly class MyContext implements Arrayable
{
    use HasToArray;

    public function __construct(
        public string $firstName,
    ) {}

    // Keep camelCase keys
    protected function propertyToKey(string $name): string
    {
        return $name;
    }
}

(new MyContext('John'))->toArray();
// ['firstName' => 'John'] instead of ['first_name' => 'John']
```

## Related

- [Guide: Arrayable DTOs](/guide/arrayable-dtos)
- [Arrayable](./arrayable)
