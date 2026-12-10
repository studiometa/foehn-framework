# #[AsAbility]

Register a class as a WordPress ability, with `wp_register_ability()`. AI agents, the REST API and WP-CLI can then find the ability and run it.

## Signature

```php
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class AsAbility
{
    public function __construct(
        public string $name,
        public string $label,
        public string $description,
        public string $capability = 'edit_posts',
        public bool $public = false,
        public string $category = 'site',
        public ?bool $readonly = null,
        public ?bool $destructive = null,
        public ?bool $idempotent = null,
    ) {}
}
```

## Parameters

| Parameter     | Type     | Default        | Description                                                                                                                                                                        |
| ------------- | -------- | -------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `name`        | `string` | required       | The ability name, `namespace/name`, with lowercase letters, digits and dashes only, such as `theme/find-events`                                                                    |
| `label`       | `string` | required       | The name that agents and lists show                                                                                                                                                |
| `description` | `string` | required       | What the ability does and when to use it. An agent reads it to choose the ability                                                                                                  |
| `capability`  | `string` | `'edit_posts'` | The capability that the current user must have to run the ability. It is the permission callback                                                                                   |
| `public`      | `bool`   | `false`        | Sets `meta.public`, which shows the ability to clients such as the REST API and the MCP adapter. On WordPress 7.0, it also sets `meta.show_in_rest`                                |
| `category`    | `string` | `'site'`       | The slug of a registered ability category. `site` and `user` are core categories. Register another one with `wp_register_ability_category()` on `wp_abilities_api_categories_init` |
| `readonly`    | `?bool`  | `null`         | Sets `meta.annotations.readonly`: the ability does not change its environment. See [Annotations](#annotations)                                                                     |
| `destructive` | `?bool`  | `null`         | Sets `meta.annotations.destructive`: `true`, the ability can delete or overwrite data; `false`, it only adds data. See [Annotations](#annotations)                                 |
| `idempotent`  | `?bool`  | `null`         | Sets `meta.annotations.idempotent`: a second run with the same input has no more effect. See [Annotations](#annotations)                                                           |

`public` does not give permission to run the ability. Only `capability` does.

## Requirements

- The class has a public `__invoke()` method.
- `__invoke()` has no parameter, or one parameter typed with the class of an input DTO.
- Each constructor parameter of the input DTO, and of each DTO in it, has a type that JSON Schema can describe. See [Schemas](#schemas).

When the class does not follow these rules, Føhn does not register it, and `wp foehn inspect problems` gives the class, the property and the fix.

## Usage

```php
<?php

namespace App\Abilities;

use Studiometa\Foehn\Attributes\AsAbility;

final readonly class FindEventsInput
{
    /**
     * @param string $month The month, as YYYY-MM
     * @param list<string> $places The slugs of the places. Empty gives all places
     * @param int $limit The maximum number of events
     */
    public function __construct(
        public string $month,
        public array $places = [],
        public int $limit = 10,
    ) {}
}

#[AsAbility(
    name: 'theme/find-events',
    label: 'Find events',
    description: 'Finds the published events of a month. Give place slugs to keep only the events at those places.',
    capability: 'read',
    public: true,
    readonly: true,
)]
final readonly class FindEvents
{
    /**
     * @return list<string> The titles of the events
     */
    public function __invoke(FindEventsInput $input): array
    {
        // …
    }
}
```

`wp foehn make:ability find-events` writes the two classes. See [Scaffolding](/guide/cli-scaffolding#make-ability).

## Schemas

The input schema comes from the constructor of the input DTO. The output schema comes from the return type of `__invoke()`.

| PHP                                                           | JSON Schema                                                 |
| ------------------------------------------------------------- | ----------------------------------------------------------- |
| `string`                                                      | `{"type": "string"}`                                        |
| `int`, `float`                                                | `{"type": "integer"}`, `{"type": "number"}`                 |
| `bool`                                                        | `{"type": "boolean"}`                                       |
| `?T`, `T\|null`                                               | `{"type": ["…", "null"]}`                                   |
| backed enum                                                   | `{"type": "string", "enum": [...]}`, from the values        |
| DTO class                                                     | `{"type": "object", "properties": …}`, from its constructor |
| `array` with `list<T>`, `T[]`                                 | `{"type": "array", "items": …}`                             |
| `array` with `array<string, T>`                               | `{"type": "object", "additionalProperties": …}`             |
| A parameter with no default                                   | Its name is in `required`                                   |
| A parameter with a default                                    | `default`                                                   |
| The text of `@param`, or the summary of the property docblock | `description`                                               |

- An object schema has `additionalProperties: false`: WordPress refuses a key that the DTO does not have.
- When the input DTO requires no value, the input schema has `default: []`, so an agent can run the ability with no input.
- The item type of an `array` comes from `@var` on the promoted property, or from `@param` on the constructor. A class name in a docblock resolves through the `use` imports of the file.
- No return type, `mixed` and `void` give no output schema. WordPress then does not check the output.

These types have no schema, and Føhn refuses them: `mixed`, no type, a union other than `T|null`, an enum with no values, `array` with no item type, keys that are not `int` or `string`, and a DTO that contains itself.

## Annotations

`readonly`, `destructive` and `idempotent` are hints for clients. Føhn writes each one that is not `null` to `meta.annotations` of `wp_register_ability()`. WordPress gives `null` to each annotation that is not set. WordPress does not check that the class does what the annotations say.

The REST run route, `/wp-abilities/v1/abilities/<name>/run`, uses the annotations to choose the one HTTP method that it accepts:

| Annotations                                                            | Method   | Input                            |
| ---------------------------------------------------------------------- | -------- | -------------------------------- |
| `readonly: true`                                                       | `GET`    | The `input` query parameter      |
| `destructive: true` and `idempotent: true` (and `readonly` not `true`) | `DELETE` | The `input` query parameter      |
| All other values, and no annotation                                    | `POST`   | The `input` key of the JSON body |

A request with an other method gets a `405` error with the code `rest_ability_invalid_method`. `destructive: true` alone, `idempotent: true` alone and `destructive: false` do not change the method. The MCP adapter gives the annotations to AI agents, which use them to know if an ability is safe to call.

`wp foehn make:ability` writes `readonly: true`, because most abilities only read data. Remove it when the ability changes data.

## Runtime

- Føhn registers the ability on `wp_abilities_api_init`. The schemas are made at discovery, so the [discovery cache](/guide/discovery-cache) stores them.
- The container builds the class when the ability runs, so constructor injection works.
- WordPress validates the input against the schema. Then Føhn builds the input DTO: each constructor parameter takes the value of the key with its name, or its default. An input that cannot become the DTO gives a `WP_Error` with the code `foehn_ability_invalid_input`.
- The output becomes JSON values: a DTO gives its public properties, a backed enum its value, an `Arrayable` its `toArray()`, a `JsonSerializable` its `jsonSerialize()`. A `WP_Error` stays a `WP_Error`.

## Related

- [Guide: Abilities](/guide/abilities)
- [`#[AsRestRoute]`](./as-rest-route)
- [`#[AsJob]`](./as-job)
- [`Arrayable`](./arrayable)
