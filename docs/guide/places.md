# Place locator

`studiometa/foehn-places` adds a place locator: a `place` post type with native fields, an address search in the editor, a spatial search on the archive, and facets. A place is any located record: a store, a dealer, an agency, a partner university.

WordPress is the source of truth. There is no remote search index and no custom REST endpoint. The search narrows the main query of the `place` archive, so native pagination, Timber pagination and [`Facets`](/guide/query-filters) work as on any archive.

## Installation

```bash
composer require studiometa/foehn-places
```

The package requires the exact same version of `studiometa/foehn`. Upgrade the two packages together.

The hooks of the package are opt-in, as every hook class of Føhn. Add `PlacesHooks` to the hooks of the project:

```php
// app/foehn.config.php
use Studiometa\Foehn\Config\FoehnConfig;
use Studiometa\Foehn\Places\Hooks\PlacesHooks;

return new FoehnConfig(hooks: [PlacesHooks::class]);
```

Without it, the post type, the `place_type` taxonomy, the address and coordinate meta keys, the settings page and the JSON-LD node are registered. These are lost:

- the contact meta keys (`phone`, `email`, `website`);
- the place meta box, with the address search, and its save;
- the token and the style of `PlacesConfig` over the options of the settings page;
- the search: the parsing of the GET parameters, the narrowing of the archive query and the `400` status of an invalid request;
- the `@places` and `@places-pkg` Twig namespaces;
- the translations of the `foehn-places` text domain.

Flush the rewrite rules after the installation and after a change of `archiveSlug`: `wp foehn rewrite:flush`.

## Configuration

The package ships a default `PlacesConfig`. Override it in `app/places.config.php`:

```php
use Studiometa\Foehn\Places\Config\PlacesConfig;

return new PlacesConfig(
    archiveSlug: 'stores',
    singular: __('Store', 'theme'),
    plural: __('Stores', 'theme'),
    schemaType: 'Store',
    accessToken: getenv('MAPBOX_ACCESS_TOKEN') ?: null,
    facetTaxonomies: ['place_type', 'place_service'],
);
```

Each option, with its default, is on the [`PlacesConfig`](/api/places-config) page. `center` and `zoom` set the map when there are no places to frame. Without a style in the config or on the settings page, the map uses `PlacesConfig::DEFAULT_STYLE` (`mapbox://styles/mapbox/light-v11`).

A facet taxonomy that does not exist or is not attached to `place` is skipped. With [`debug`](/api/foehn-config) on, a notice says so.

## The model

`Place` extends `Studiometa\Foehn\Models\Post`. It is not final: a project extends it and maps its subclass to `place`. The project mapping wins, so `Place::query()`, `Timber::get_posts()` and the search give the project class.

```php
#[AsTimberModel('place')]
#[AsPostMeta(key: 'partner_since', type: 'integer', control: 'number', label: 'Partner since')]
final class Place extends \Studiometa\Foehn\Places\Models\Place
{
    public function partnerSince(): ?int
    {
        return $this->meta('partner_since');
    }
}
```

A project field with a `control` is edited in the "Fields" meta box of [`#[AsPostMeta]`](/api/as-post-meta).

| Method                                            | Returns                                                           |
| ------------------------------------------------- | ----------------------------------------------------------------- |
| `coordinates()`                                   | `PlaceCoordinates`, or `null` when missing, incomplete or invalid |
| `isLocatable()`                                   | Whether the place has valid coordinates                           |
| `addressLines()`                                  | Street, postal code and city, country                             |
| `street()`, `postalCode()`, `city()`, `country()` | The address fields, or `null`                                     |
| `phone()`, `phoneUri()`, `email()`, `website()`   | The contact fields, `null` when `contactFields` is off            |
| `types()`                                         | The `place_type` terms                                            |
| `Place::locatable()`                              | Every published place with coordinates                            |

`PlaceCoordinates::toLngLat()` gives the Mapbox order, `[longitude, latitude]`. A place is never placed at `[0, 0]` because of missing values. Zero itself is a valid coordinate.

The registered keys are `latitude`, `longitude`, `street`, `postal_code`, `city` and `country`, and `phone`, `email` and `website` when `contactFields` is on. All are in the REST API. Turning `contactFields` off keeps the stored values.

## Editing

The place meta box has the address search, the location, the address and, when `contactFields` is on, the contact. A save:

- needs the nonce and the right to edit the post, and skips autosaves and revisions;
- keeps a field absent from the request, so a save without the meta box clears nothing;
- saves the coordinates as a pair: a value out of range, or a missing half, keeps the stored coordinates and shows an error in the meta box;
- keeps a numeric zero, and sanitizes text, email, URL and phone values.

The address search is a standalone `MapboxGeocoder` of `@studiometa/ui-mapbox`. A result fills the latitude and the longitude (rounded to six decimal places), the street, the postal code, the city and the country. A field that the result does not give keeps its value. Every field stays editable, and nothing is saved before the post is. The geocoder uses the content language of a multilingual site, else the admin language.

The script is prebuilt in `packages/places/dist/`, from `packages/places/assets/`, and printed in the meta box only. CI fails when the committed build is out of date. Rebuild it with `npm run -w @studiometa/foehn-places-admin build`.

## Settings

**Places → Place locator settings** holds the Mapbox access token and the map style. The token is public: it is printed in the page markup. Restrict it to the URLs of the site in the Mapbox account.

A non-null `accessToken` or `style` in `PlacesConfig` wins over the option. The settings page then shows the value read-only. Without a token, the address search is not rendered, and a notice links to the settings page.

## Search

The archive reads one GET contract:

| Parameter        | Values                       | Meaning                                             |
| ---------------- | ---------------------------- | --------------------------------------------------- |
| `q`              | text, at most 100 characters | Title, description and address, without case        |
| `view`           | `list`, `map`                | Result projection. Default `list`                   |
| `near`           | `latitude,longitude`         | Origin of a radius search, rounded to five decimals |
| `radius`         | one of `radiusOptions`       | Kilometres around `near`. Dropped without `near`    |
| `bbox`           | `west,south,east,north`      | A map area                                          |
| a facet taxonomy | `name[]=slug` or `name=a,b`  | Selected terms                                      |

An empty value is absent. `near` and `bbox` together, a repeated parameter, an unknown `view`, a radius outside the options, a coordinate out of range, a malformed value, an unknown term, and a `near`, `radius` or `bbox` whose feature is off answer `400`, for the page and for its sections. An unknown term never turns the archive into a `404`.

`near` and `bbox` can come from raw map values: a number keeps the full precision JavaScript prints (`0.30000000000000004`, `1e-7`), and the server rounds it to five decimals. `bbox` longitudes can come from raw map bounds: a span of 360° or more removes the longitude constraint, and an area across the antimeridian works.

`PlaceSearchRequest::toQueryArgs()` gives the request as query arguments, for a link that keeps it (pagination, the view switch). Each taxonomy is one comma-separated value (`place_type=a,b`), so `add_query_arg()` and `http_build_query()` write the form that the parser and the page cache read.

With `near`, places within the radius come nearest first (Haversine distance). Without it, places come by title, or in order of relevance when [foehn-search](#with-foehn-search) does the text match. On a multilingual site, a place of another language is never in the result or the facet counts.

```php
use Studiometa\Foehn\Places\Search\PlaceSearch;

$result = PlaceSearch::current();

$result->invalid;      // a 400 request
$result->total;        // matching places
$result->list();       // the places of the current page, in the list view
$result->map();        // the map places, empty above mapResultLimit
$result->mapLimitExceeded;
$result->markers();    // id, [lng, lat], title and link of each map place
$result->distance($place); // metres from near, or null
$result->facets;       // FacetOption lists, by taxonomy
$result->bounds;       // [[west, south], [east, north]] to frame, or null
```

Each facet is counted with the text and position scope and the other facet groups, and without its own group.

`PlaceSearchResult` has these members:

| Member                        | Type                               | Value                                                                |
| ----------------------------- | ---------------------------------- | -------------------------------------------------------------------- |
| `request`                     | `PlaceSearchRequest`               | The parsed request: `q`, `view`, `near`, `radius`, `bbox`, `terms`.  |
| `invalid`                     | `bool`                             | `true` for a request that answers `400`.                             |
| `features`                    | `array{near: bool, area: bool}`    | The position features that are on.                                   |
| `total`                       | `int`                              | The number of matching places.                                       |
| `page`, `pages`               | `int`                              | The current page and the number of pages of the list.                |
| `places`                      | `list<Place>`                      | The places of the main query: a page of the list, or the map places. |
| `mapLimitExceeded`            | `bool`                             | `true` when the total is above `mapResultLimit`.                     |
| `distances`                   | `array<int, float>`                | The distance from `near`, in metres, by place id.                    |
| `facets`                      | `array<string, list<FacetOption>>` | The facet options, by taxonomy.                                      |
| `bounds`                      | `?array`                           | The area to frame, as `[[west, south], [east, north]]`.              |
| `list()`                      | `list<Place>`                      | The places of the list view. Empty in the map view.                  |
| `map()`                       | `list<Place>`                      | The places of the map view. Empty above `mapResultLimit`.            |
| `markers()`                   | `list<array>`                      | The `id`, `lngLat`, `title` and `link` of each map place.            |
| `distance(Place\|int $place)` | `?float`                           | The distance of a place from `near`, in metres.                      |
| `selected()`                  | `array<string, list<string>>`      | The selected term slugs, by taxonomy.                                |

## With foehn-search

Without other packages, `q` is a substring match without case: "galery" does not find "Gallery". With [`studiometa/foehn-search`](/guide/search), the Loupe index does the text match. It has typo tolerance and stemming, and it gives the matches in order of relevance.

`foehn-places` does not require `foehn-search`. Install it, and give `place` a search document:

```bash
composer require studiometa/foehn-search
```

```php
use Studiometa\Foehn\Search\Attributes\AsSearchDocument;
use Studiometa\Foehn\Search\Contracts\SearchDocumentInterface;
use Studiometa\Foehn\Search\Document;
use WP_Post;

#[AsSearchDocument(postType: 'place')]
final class PlaceDocument implements SearchDocumentInterface
{
    public function toDocument(WP_Post $post): ?array
    {
        return [
            ...Document::fromPost($post),
            'city' => (string) get_post_meta($post->ID, 'city', true),
            'country' => (string) get_post_meta($post->ID, 'country', true),
        ];
    }
}
```

Add the fields of the document to `searchableAttributes` of the `SearchConfig`, then run `wp foehn-search reindex`. The places are then also in the site search (`?s=`).

The search then works as follows:

- The index of the current language gives the ids of the places that match `q`. The search then applies `bbox`, `near` and the facets to these ids, as without the index.
- Without `near`, the places come in order of relevance. With `near`, they come nearest first.
- A place matches only through the fields of its document. A field that is not in the document is not searched.

Without the `foehn-search` classes, or when no search document has `place` as its post type, the substring match stays.

### Suggestions

With the index, the text field of `Filters.twig` can show suggestions while a visitor types. The suggestions are only places, and a suggestion is a link that opens the place page.

`PlacesView::suggestionsUrl()` gives the URL of the place suggestions: the [suggestions endpoint](/guide/search#suggestions) of `foehn-search` with `post_type=place` and the language of the page. It reads the URL through the `foehn/search/suggestions_url` filter, so `foehn-places` does not require `foehn-search`. Without `foehn-search`, or when `place` has no search document, it gives `null`, and the template renders a plain text field.

With a URL, `Filters.twig` writes this markup:

```html
<div
  class="places-filters__search"
  data-component="SearchSuggestions"
  data-option-endpoint="…?post_type=place&amp;lang=en"
>
  <label for="place-search-q">Search</label>
  <input
    id="place-search-q"
    type="search"
    name="q"
    …
    data-ref="input"
    autocomplete="off"
    aria-controls="place-search-suggestions"
  />
  <ul id="place-search-suggestions" class="places-filters__suggestions" data-ref="list" hidden></ul>
</div>
```

The package ships no script for the suggestions. The theme registers a `SearchSuggestions` component: it adds `q` to the `endpoint` option, requests the URL while the visitor types in the `input` ref, and writes each `{ id, title, type, url }` result as a link in the `list` ref. The demo has one in `theme/assets/js/components/SearchSuggestions.js`, which its header search field also uses. Without the component, the list stays hidden and the field searches as before. Enter still submits `q` to the locator.

## Archive page

The package renders the fragments of the archive. The theme owns the page: a template controller for `archive-place`, a page template, and four section wrappers.

```php
use Studiometa\Foehn\Attributes\AsTemplateController;
use Studiometa\Foehn\Contracts\TemplateControllerInterface;
use Studiometa\Foehn\Contracts\ViewEngineInterface;
use Studiometa\Foehn\Places\Search\PlaceSearch;
use Studiometa\Foehn\Places\View\PlacesView;
use Studiometa\Foehn\Views\TemplateContext;

#[AsTemplateController('archive-place', priority: 5)]
final readonly class PlaceArchiveController implements TemplateControllerInterface
{
    public function __construct(
        private ViewEngineInterface $view,
        private PlacesView $places,
    ) {}

    public function handle(TemplateContext $context): string
    {
        return $this->view->render(
            'pages/archive-place',
            $context->with('result', PlaceSearch::current())->with('places', $this->places),
        );
    }
}
```

`PlaceSearch::current()` runs once. Every template receives the same `result`, and `places` (`PlacesView`): the configuration, the resolved Mapbox token and style, the section names, and the URLs that keep the request.

| Member of `PlacesView`                                                 | Returns                                                                                                            |
| ---------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------ |
| `config`                                                               | The `PlacesConfig`.                                                                                                |
| `sections()`                                                           | `place-filters,place-summary,place-results,place-pagination`, the sections that a change updates together.         |
| `accessToken()`                                                        | The Mapbox token: the config value, else the settings page, else `''`.                                             |
| `style()`                                                              | The Mapbox style: the config value, else the settings page, else `DEFAULT_STYLE`.                                  |
| `archiveUrl()`                                                         | The URL of the `place` archive, or the home URL.                                                                   |
| `url(PlaceSearchRequest $request, array $changes = [], int $page = 1)` | The archive URL of the request with changes, on a page of the list. A `null` or empty change removes the argument. |
| `geocoderOptions()`                                                    | The language of the page, then `geocoderOptions` of the config.                                                    |
| `suggestionsUrl()`                                                     | The URL of the place suggestions of `foehn-search`, or `null`. See [Suggestions](#suggestions).                    |
| `mapOptions(PlaceSearchResult $result)`                                | The style, and the bounds to frame on the first load.                                                              |
| `taxonomyLabel(string $taxonomy)`                                      | The plural label of a facet taxonomy.                                                                              |
| `distance(float $metres)`                                              | A distance as a visitor reads it: `850 m`, `2.4 km`, with the decimal separator of the locale.                     |

```twig
{# templates/pages/archive-place.twig #}
{% extends 'layouts/base.twig' %}

{% block content %}
  {{ foehn_section('place-summary', { result, places }) }}

  {% include '@places/Geocoder.twig' with { result, places } only %}
  {{ foehn_section('place-filters', { result, places }) }}

  {% if result.request.view == 'map' and not result.invalid %}
    {% embed '@places/Map.twig' with { result, places } only %}
      {% block items %}
        {{ foehn_section('place-results', { result, places }) }}
      {% endblock %}
    {% endembed %}
  {% else %}
    {{ foehn_section('place-results', { result, places }) }}
  {% endif %}

  {{ foehn_section('place-pagination', { result, places }) }}
{% endblock %}
```

Each section wrapper includes its package template:

```twig
{# templates/sections/place-filters.twig #}
{% include '@places/Filters.twig' with { result, places } only %}
```

| Section            | Package template  |
| ------------------ | ----------------- |
| `place-filters`    | `Filters.twig`    |
| `place-summary`    | `Summary.twig`    |
| `place-results`    | `Results.twig`    |
| `place-pagination` | `Pagination.twig` |

The geocoder and the map shell are never inside a section: a Fetch update morphs the four sections, never the Mapbox input or the map canvas.

## Templates

| Template          | Renders                                                                                       |
| ----------------- | --------------------------------------------------------------------------------------------- |
| `Filters.twig`    | The GET form: text and suggestions, facets, the position controls that are on, Clear position |
| `Facet.twig`      | One facet group: a checkbox per term, with its count                                          |
| `Geocoder.twig`   | The address search. Nothing when `nearSearch` is off or there is no token                     |
| `Summary.twig`    | The total, the position scope, the view switch and the status region                          |
| `ViewSwitch.twig` | The list and map links, with the current request                                              |
| `Results.twig`    | `PlaceList.twig` or `MapItems.twig`, the refine-search state, and `data-bounds`               |
| `PlaceList.twig`  | The places of the current page                                                                |
| `MapItems.twig`   | The map places, each a `MapboxClusterItem` with `id="place-{ID}"`                             |
| `PlaceItem.twig`  | One place: title, distance, types, address, contact                                           |
| `PlacePopup.twig` | The popup of a selected marker                                                                |
| `Map.twig`        | `StoreLocator`, `MapboxMap`, `MapboxCluster`, the navigation control, Search this area        |
| `Pagination.twig` | The pages of the list. Nothing in the map view                                                |
| `Empty.twig`      | No match, or an invalid request, with a link to the unfiltered archive                        |

The templates escape every value. The theme owns the layout, the map height and the CSS.

### Map markers

`MapboxCluster` draws the markers of `Map.twig` as Mapbox layers, so CSS cannot style them. Give `Map.twig` a `cluster` value to set the options of `MapboxCluster`. The keys are the option names in camelCase. Each key becomes a `data-option-<kebab-name>` attribute: an array is written as JSON, a scalar as it is.

```twig
{% set cluster = {
  clustersPaint: {
    'circle-color': '#ffffff',
    'circle-stroke-color': '#222222',
    'circle-stroke-width': 1,
    'circle-radius': ['step', ['get', 'point_count'], 14, 5, 18, 10, 22]
  },
  clusterCountLayout: {
    'text-field': ['get', 'point_count_abbreviated'],
    'text-font': ['DIN Pro Medium', 'Arial Unicode MS Regular'],
    'text-size': 11
  },
  clusterCountPaint: { 'text-color': '#222222' },
  unclusteredPointPaint: { 'circle-color': '#222222', 'circle-radius': 4 }
} %}

{% embed '@places/Map.twig' with { result, places, cluster } only %}
  {% block items %}{{ foehn_section('place-results', { result, places }) }}{% endblock %}
{% endembed %}
```

| Option                                                | Sets                                         |
| ----------------------------------------------------- | -------------------------------------------- |
| `clustersPaint`, `clustersLayout`                     | The `circle` layer of a cluster              |
| `clusterCountPaint`, `clusterCountLayout`             | The `symbol` layer of the count of a cluster |
| `unclusteredPointPaint`, `unclusteredPointLayout`     | The layer of one place                       |
| `unclusteredPointLayerType`                           | The type of that layer, `circle` by default  |
| `clusterRadius`, `clusterMaxZoom`, `clusterMinPoints` | The clustering of the GeoJSON source         |

A value replaces the package default of its option. It does not merge with it: a `clusterCountLayout` without `text-field` shows no count. Without `cluster`, the defaults of `@studiometa/ui-mapbox` apply. A `text-font` must be a font of the glyphs of the map style: the Mapbox `light-v11` style has `DIN Pro` and `Arial Unicode MS`.

### Overrides

`PlacesHooks` registers two Twig namespaces on `timber/locations`:

| Namespace     | Looks in                                                                           |
| ------------- | ---------------------------------------------------------------------------------- |
| `@places`     | `templates/places/` of the child theme, then of the parent theme, then the package |
| `@places-pkg` | The package only                                                                   |

A file in `templates/places/` replaces the package template of the same name. To add to a template without copying it, include the package one through `@places-pkg`. Every package template reaches the others through `@places`, so an override applies everywhere:

```twig
{# templates/places/PlaceItem.twig: the package item, then a project field #}
{% include '@places-pkg/PlaceItem.twig' %}
{% if place.openingHours() %}
  <p class="places-item__hours">{{ place.openingHours()|e }}</p>
{% endif %}
```

### Translations

The strings of the templates use the `foehn-places` text domain. The package ships its French translation in `languages/foehn-places-fr_FR.mo`. `PlacesHooks` loads the file of the locale of the request on `init`, and loads it again on `change_locale`. When `WP_LANG_DIR/plugins/foehn-places-<locale>.mo` is readable, it loads this file of the project, and not the file of the package. With Polylang, the locale is the language of the page, so `/fr/` pages show "8 lieux", "Liste" and "Carte". A locale without a file keeps the English strings.

To change a string for one project, use the `gettext` filter, or override the template. An override keeps the `foehn-places` domain for the package strings, so they stay translated.

The distance of a place uses the decimal separator of the locale: `2.4 km` in English, `2,4 km` in French.

To add a language to the package, or after a change to a string, see [Package translations](/guide/multilingual#package-translations).

## Browser integration

The package ships no front-end script. The templates emit declarative markup for `@studiometa/ui` and `@studiometa/ui-mapbox`, on the `next` release line:

```bash
npm install @studiometa/js-toolkit@next @studiometa/ui@next @studiometa/ui-mapbox@next mapbox-gl @mapbox/mapbox-gl-geocoder
```

```js
import "@studiometa/ui/autoload";
import "@studiometa/ui-mapbox/autoload";
import "mapbox-gl/dist/mapbox-gl.css";
import "@mapbox/mapbox-gl-geocoder/dist/mapbox-gl-geocoder.css";
```

- The filter form is a GET form with `Action Fetch`. A change submits it after 300 ms. `Fetch` requests the four sections in one request: its `params` option adds `foehn_sections` to the destination URL, so back and forward also request the sections of the URL they restore. It morphs them (`mode="morph"`, `selector="[data-foehn-section]"`), and writes the archive URL with the form fields to the history, never `?foehn_sections=`. Back and forward update the sections only.
- An empty position control is disabled, so the form never submits `near=` or `bbox=`.
- A geocoder result writes `near` into the form, turns `bbox` off and submits. The radius control appears with `near`; without one, the server applies `defaultRadius`.
- The map frames `result.bounds` on the first load (`bounds` and `fitBoundsOptions` of the map options) and after each update (the `data-bounds` of the results). A `bbox` request has no bounds, so the map keeps the area the visitor chose.
- Search this area shows only after a move made by the visitor (`map-moveend` with an `originalEvent`), never after a `fitBounds()`. It submits the raw map bounds; the server normalizes them.
- The form sets `aria-busy` and writes a loading text, then an error text, into the `place-status` region of the summary. A failed request (a `400` included) keeps the last sections.
- Each map item is the sidebar row and the map feature: `StoreLocator` selects it from a click in the list or on a marker. `id="place-{ID}"` keeps the node of a place that stays after a morph.

In an `Action` effect with a target, such as `MapboxMap(#place-map) -> …`, `$el` is the element of the target. The element of the action is `action.$el`.

### Without JavaScript, token or network

- Without JavaScript, the form reloads the archive with the search: text, facets, pagination and the view switch work. The geocoder and Search this area need JavaScript.
- Without a token, the geocoder is not rendered and the map view says the map is not available, then lists the places.
- Without coordinates, a place is in no result.
- Without Mapbox network access, the server-rendered list and links stay.

## Page cache

Position requests are not page cached: `near`, `radius` and `bbox` are not cache query arguments, so every positioned page and section request is a bypass. Key the other arguments, so an unpositioned search is a cached page and a cached section response:

```php
// app/page-cache.config.php
return new PageCacheConfig(
    // …
    cacheQueryArgs: [
        'q' => '^[A-Za-z0-9-]{1,100}$',
        'view' => ['list', 'map'],
        'place_type' => '^[a-z0-9-]+(?:,[a-z0-9-]+)*$',
    ],
);
```

Add one entry per facet taxonomy. Pagination is a path and needs no entry. An empty `q`, as the form submits it, is absent from the key. A text with a space or an accent is outside the characters the cache writes to a file name, so it is a bypass.

## Limits

- The search loads the places of the current language in PHP. It targets about 250 places. For typo tolerance, use [foehn-search](#with-foehn-search).
- The map shows at most `mapResultLimit` places, one DOM node each. Above it, the map asks to refine the search.
- The list is paginated with `listPageSize`, without upper limit.
- Facets are taxonomies. An address field is not a facet: a project that filters by country uses a taxonomy.

## JSON-LD

Each single place page gets a node of the type `schemaType`, with `name`, `url`, `description`, `image`, a `PostalAddress`, `GeoCoordinates` when the place has coordinates, and `telephone`, `email` and `sameAs` when contact fields are on and filled. See [JSON-LD](/guide/json-ld).
