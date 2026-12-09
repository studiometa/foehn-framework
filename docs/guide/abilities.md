# Abilities

An ability is one task of a site that a program can find and run: find the events of a month, update the stock of a product, rebuild a menu. The Abilities API of WordPress registers each ability with a name, a description, a JSON Schema of its input and its output, and a permission check. AI agents (through the [MCP adapter](https://github.com/WordPress/mcp-adapter)), the REST API and WP-CLI then read the list and run the abilities.

In WordPress, you call `wp_register_ability()` on `wp_abilities_api_init` and write the JSON Schemas by hand. With Føhn, you write a class with `#[AsAbility]` and an input DTO. Discovery registers the ability, and Føhn makes the schemas from the types of your code.

```bash
wp foehn make:ability find-events --description="Finds the published events of a month."
```

The parameters of the attribute are in the [`#[AsAbility]` reference](/api/as-ability).

## Write an ability

An ability is two classes: the input DTO and the ability.

```php
<?php
// app/Abilities/FindEventsInput.php

namespace App\Abilities;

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
```

```php
<?php
// app/Abilities/FindEvents.php

namespace App\Abilities;

use App\Models\Event;
use Studiometa\Foehn\Attributes\AsAbility;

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
     * @return list<EventSummary>
     */
    public function __invoke(FindEventsInput $input): array
    {
        // Query the events, and return one EventSummary for each
    }
}
```

`EventSummary` is a DTO too: Føhn makes the output schema from its constructor, and the output becomes an array of its public properties.

Føhn makes this input schema from `FindEventsInput`:

```json
{
  "type": "object",
  "properties": {
    "month": { "description": "The month, as YYYY-MM", "type": "string" },
    "places": {
      "description": "The slugs of the places. Empty gives all places",
      "type": "array",
      "items": { "type": "string" },
      "default": []
    },
    "limit": { "description": "The maximum number of events", "type": "integer", "default": 10 }
  },
  "required": ["month"],
  "additionalProperties": false
}
```

A parameter with no default is required. The text of the `@param` tag is the description. The full list of types is in [Schemas](/api/as-ability#schemas).

## Choose the capability first

`capability` is the permission check: WordPress runs the ability only for a user who has this capability. The default is `edit_posts`.

`public: true` does not change who can run the ability. It shows the ability to clients: it sets `meta.public`, which the REST API and the MCP adapter read. But an agent that can see an ability will call it. So choose the smallest capability that the task needs before you make an ability public. An ability that changes content needs the capability that changes this content, not `read`.

On WordPress 7.0, the REST API does not read `meta.public`. Føhn then also sets `meta.show_in_rest`.

## Tell clients what the ability changes

Three arguments tell clients what the ability does to the site. Føhn writes them to `meta.annotations`. When you do not set one, it stays `null`: not known.

- `readonly: true`: the ability only reads data, such as `FindEvents`.
- `destructive: true`: the ability can delete or overwrite data. `destructive: false`: it only adds data.
- `idempotent: true`: a second run with the same input has no more effect, such as "set the stock to 5".

AI agents read these hints to know if an ability is safe to call. The REST API reads them to choose the HTTP method of the run route: `GET` for a read-only ability, `DELETE` for an ability that is destructive and idempotent, and `POST` for all others. The full rules are in [Annotations](/api/as-ability#annotations).

`wp foehn make:ability` sets `readonly: true`. Remove it, or set `destructive` and `idempotent`, when the ability changes data. A wrong hint is worse than no hint: an agent can run an ability marked read-only without care.

## Write the description for an agent

An agent reads `description` to choose an ability, and the descriptions of the input properties to fill the input. A vague description makes an agent call the wrong ability, or call the right one with the wrong values. Say what the ability does, what it returns, and when to use it. Give each input property a `@param` text that says its format and its effect.

## Types with no schema

Føhn refuses a type that JSON Schema cannot describe, because an agent that reads a vague schema sends a wrong input:

- `mixed`, or a parameter with no type;
- `array` with no item type: add `@param list<string> $tags` or `@var list<string>`;
- a union other than `T|null`, such as `int|string`;
- an enum with no values: make it a backed enum;
- a DTO that contains itself.

Føhn does not register the ability, and the problem names the class, the property and the fix:

```bash
wp foehn discovery:clear
wp foehn inspect problems
```

## Run an ability

With the REST API, a logged-in user lists the public abilities and runs one:

```bash
curl -u admin:app-password https://example.com/wp-json/wp-abilities/v1/abilities
curl -u admin:app-password -G https://example.com/wp-json/wp-abilities/v1/abilities/theme/find-events/run \
  --data-urlencode 'input[month]=2026-12'
```

`FindEvents` is read-only, so the run route takes `GET`, with the input in the query string. An ability with no annotations takes `POST`, with the input in the JSON body:

```bash
curl -u admin:app-password -X POST https://example.com/wp-json/wp-abilities/v1/abilities/shop/update-stock/run \
  -H 'Content-Type: application/json' -d '{"input": {"product": 12, "stock": 5}}'
```

In PHP, `wp_get_ability('theme/find-events')->execute(['month' => '2026-12'])` validates the input, checks the permission and runs the class.

To give AI agents access, install the [MCP adapter](https://github.com/WordPress/mcp-adapter) plugin. From version 0.6.0, it reads `meta.public`. Føhn does not ship an MCP server and does not wrap the adapter.

## Categories

Each ability is in a category. The default is `site`, a category of WordPress core. `user` is a core category too. To use your own category, register it on `wp_abilities_api_categories_init` before you use its slug:

```php
#[AsAction('wp_abilities_api_categories_init')]
public function registerCategories(): void
{
    wp_register_ability_category('events', [
        'label' => 'Events',
        'description' => 'Abilities that find and change events.',
    ]);
}
```

## Related

- [`#[AsAbility]`](/api/as-ability)
- [Scaffolding: make:ability](/guide/cli-scaffolding#make-ability)
- [REST API](/guide/rest-api)
- [AI Agents](/guide/ai-agents)
