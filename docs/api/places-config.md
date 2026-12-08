# PlacesConfig

Configuration of the place locator: the post type labels, the Mapbox map, the facets and the search features.

::: tip Package
This class comes from `studiometa/foehn-places`. Install it with `composer require studiometa/foehn-places`.
:::

## Signature

```php
<?php

namespace Studiometa\Foehn\Places\Config;

final readonly class PlacesConfig
{
    public const string DEFAULT_STYLE = 'mapbox://styles/mapbox/light-v11';

    public function __construct(
        public string $archiveSlug = 'place',
        public string $singular = 'Place',
        public string $plural = 'Places',
        public string $typeSingular = 'Place type',
        public string $typePlural = 'Place types',
        public bool $contactFields = true,
        public string $schemaType = 'Place',
        #[\SensitiveParameter]
        public ?string $accessToken = null,
        public ?string $style = null,
        public array $center = [2.5, 47.0],
        public float $zoom = 5,
        public array $geocoderOptions = [],
        public array $facetTaxonomies = ['place_type'],
        public int $listPageSize = 24,
        public int $mapResultLimit = 250,
        public bool $nearSearch = true,
        public bool $areaSearch = true,
        public array $radiusOptions = [10, 25, 50, 100],
        public int $defaultRadius = 25,
    ) {}
}
```

## Constructor parameters

| Parameter         | Type                   | Default             | Description                                                                                                                  |
| ----------------- | ---------------------- | ------------------- | ---------------------------------------------------------------------------------------------------------------------------- |
| `archiveSlug`     | `string`               | `'place'`           | The slug of the archive and of the single places. A change needs `wp foehn rewrite:flush`.                                   |
| `singular`        | `string`               | `'Place'`           | The singular label of the post type.                                                                                         |
| `plural`          | `string`               | `'Places'`          | The plural label of the post type.                                                                                           |
| `typeSingular`    | `string`               | `'Place type'`      | The singular label of the `place_type` taxonomy.                                                                             |
| `typePlural`      | `string`               | `'Place types'`     | The plural label of the `place_type` taxonomy.                                                                               |
| `contactFields`   | `bool`                 | `true`              | The phone, email and website fields. Turning them off keeps the stored values.                                               |
| `schemaType`      | `string`               | `'Place'`           | The schema.org type of the JSON-LD node of a place.                                                                          |
| `accessToken`     | `?string`              | `null`              | The Mapbox access token. When not `null`, it wins over the settings page.                                                    |
| `style`           | `?string`              | `null`              | The Mapbox style URL. When not `null`, it wins over the settings page. With no value anywhere, the style is `DEFAULT_STYLE`. |
| `center`          | `array{float, float}`  | `[2.5, 47.0]`       | The center of a map with no places to frame, as `[longitude, latitude]`.                                                     |
| `zoom`            | `float`                | `5`                 | The zoom of a map with no places to frame.                                                                                   |
| `geocoderOptions` | `array<string, mixed>` | `[]`                | Options of the Mapbox geocoder. A `language` here wins over the language of the page.                                        |
| `facetTaxonomies` | `list<string>`         | `['place_type']`    | The taxonomies offered as facets. Each one must be attached to `place`.                                                      |
| `listPageSize`    | `int`                  | `24`                | The number of places on a page of the list. Must be positive.                                                                |
| `mapResultLimit`  | `int`                  | `250`               | The most places a map shows. Must be positive.                                                                               |
| `nearSearch`      | `bool`                 | `true`              | A visitor can search around an address (`near` and `radius`).                                                                |
| `areaSearch`      | `bool`                 | `true`              | A visitor can search the visible map area (`bbox`).                                                                          |
| `radiusOptions`   | `list<int>`            | `[10, 25, 50, 100]` | The radii offered around an address, in kilometres.                                                                          |
| `defaultRadius`   | `int`                  | `25`                | The radius of a `near` request with no radius. With `nearSearch` on, it must be one of `radiusOptions`.                      |

The constructor throws an `InvalidArgumentException` when `defaultRadius` is not in `radiusOptions` (with `nearSearch` on), or when `listPageSize` or `mapResultLimit` is not positive.

A facet taxonomy that does not exist or is not attached to `place` is skipped. With [`debug`](/api/foehn-config) on, a notice says so.

## Usage

The package ships the default config. Override it in `app/places.config.php`:

```php
<?php
// app/places.config.php

use Studiometa\Foehn\Places\Config\PlacesConfig;

return new PlacesConfig(
    archiveSlug: 'stores',
    singular: __('Store', 'theme'),
    plural: __('Stores', 'theme'),
    schemaType: 'Store',
    accessToken: getenv('MAPBOX_ACCESS_TOKEN') ?: null,
    center: [6.13, 49.61],
    zoom: 8,
    facetTaxonomies: ['place_type', 'place_service'],
);
```

## Related

- [Guide: Places](/guide/places)
- [`SearchConfig`](./search-config)
