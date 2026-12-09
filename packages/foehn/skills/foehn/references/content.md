# Content model

Post types, taxonomies, post meta, dates, model queries, sample content and menus with WP-CLI, settings pages and seeders.

Docs: [Post types](https://studiometa.github.io/foehn-framework/guide/post-types.md), [Taxonomies](https://studiometa.github.io/foehn-framework/guide/taxonomies.md), [Querying posts](https://studiometa.github.io/foehn-framework/guide/querying-posts.md), [Settings pages](https://studiometa.github.io/foehn-framework/guide/settings-pages.md), [Seeders](https://studiometa.github.io/foehn-framework/guide/seeders.md).

## `#[AsPostType]`

Put it on a class that extends `Studiometa\Foehn\Models\Post` (itself a `Timber\Post`). Arguments, with defaults:

| Argument             | Default                                                                        |
| -------------------- | ------------------------------------------------------------------------------ |
| `name`               | required, the post type slug                                                   |
| `singular`, `plural` | `null`; labels are generated from them                                         |
| `public`             | `true`                                                                         |
| `hasArchive`         | `false`                                                                        |
| `showInRest`         | `true` (the block editor needs it)                                             |
| `menuIcon`           | `null` (a dashicon name such as `'dashicons-cart'`)                            |
| `supports`           | `['title', 'editor', 'thumbnail']`                                             |
| `taxonomies`         | `[]`                                                                           |
| `rewriteSlug`        | `null`                                                                         |
| `hierarchical`       | `false`                                                                        |
| `menuPosition`       | `null`                                                                         |
| `labels`             | `[]`, merged over the generated labels                                         |
| `rewrite`            | `null`; an array for the full `rewrite` argument, `false` to turn rewrites off |

For anything else, implement `Studiometa\Foehn\Contracts\ConfiguresPostType`. The `PostTypeBuilder` has `setLabels`, `setCustomLabels`, `setPublic`, `setHasArchive`, `setShowInRest`, `setMenuIcon`, `setSupports`, `setTaxonomies`, `setRewriteSlug`, `setHierarchical`, `setMenuPosition`, `setRewrite` and `setExtraArgs` (any other `register_post_type()` argument).

```php
public static function configurePostType(PostTypeBuilder $builder): PostTypeBuilder
{
    return $builder
        ->setRewrite(['slug' => 'projects', 'with_front' => false])
        ->setMenuPosition(5)
        ->setExtraArgs(['capability_type' => 'project', 'map_meta_cap' => true]);
}
```

The class becomes Timber's class for that post type. Methods you add are callable in Twig: `{{ post.client }}`, `{% for fact in post.facts %}`.

Built-in models: `Studiometa\Foehn\Models\Post` (mapped to `post`) and `Studiometa\Foehn\Models\Page` (mapped to `page`). To map another existing type, such as an attachment or a plugin's type, put `#[AsTimberModel('product')]` on a class that extends `Timber\Post`. It registers the class map only, not a post type. It also works on a `Timber\Term` subclass, for an existing taxonomy such as `category`.

## Method names a model must not reuse

A model extends `Timber\Post`. Twig resolves `{{ post.date }}` to the method `date()`, and Timber's own code calls its methods. A method you add with the same name as a parent method replaces it everywhere. A `private` or `protected` one, or one with an incompatible signature, is a fatal error when PHP loads the class.

Public methods of `Studiometa\Foehn\Models\Post` with Timber 2.5:

`ancestors`, `author`, `authors`, `can_edit`, `categories`, `category`, `children`, `comment_count`, `comment_form`, `comments`, `content`, `convert`, `css_class`, `date`, `edit_link`, `excerpt`, `field_object`, `format`, `gallery`, `get_field`, `get_method_values`, `has_field`, `has_term`, `import`, `import_field`, `link`, `meta`, `modified_author`, `modified_date`, `modified_time`, `modified_timestamp`, `name`, `next`, `paged_content`, `pagination`, `parent`, `password_required`, `path`, `post_class`, `prev`, `preview`, `raw_meta`, `setup`, `tags`, `teardown`, `terms`, `thumbnail`, `thumbnail_id`, `time`, `timestamp`, `title`, `type`, `update`, `wp_object`; static: `build`, `query`, `find`, `all`, `first`, `count`, `exists`.

Protected: `get_info`, `fetch_meta`, `get_entity_name`, `get_object_type`, `get_post_preview_id`, `get_post_preview_object`, `get_revised_data_from_method`, `maybe_show_password_form`, `content_handle_no_teaser_block`; static `get_wp_link_page`, `is_previewing`. Public properties such as `ID`, `slug`, `post_type`, `post_date` and `menu_order` are reserved too.

The list changes with the Timber version. Print it for the installed version:

```bash
wp eval 'echo implode(" ", get_class_methods(\Studiometa\Foehn\Models\Post::class)), "\n";'
```

Give an accessor a name that is not in the list: a meta key `date` gets `eventDate()`, not `date()`. To read such a key without an accessor, use `post.meta('date')` in Twig. `make:post-type --meta` writes no accessor for a key whose method the parent has, and says so in its `notes`.

## Queries

`Studiometa\Foehn\Models\Post` uses the `QueriesPostType` trait:

```php
Project::all();                 // every published project (limit: -1)
Project::all(limit: 10);
Project::find(42);              // ?Project
Project::first(['meta_key' => 'featured', 'meta_value' => '1']);
Project::count();
Project::exists();

Project::query()
    ->limit(6)
    ->page(2)
    ->orderBy('date', 'DESC')
    ->orderByMeta('year', 'DESC', numeric: true)
    ->whereTax('project_category', ['osaka', 'winter'])          // field: 'slug', operator: 'IN'
    ->whereMeta('client', 'Acme')                                  // compare: '='
    ->exclude($current->ID)
    ->get();                                                       // list of Project
```

Other builder methods: `offset`, `status`, `include`, `taxRelation`, `metaRelation`, `search`, `byAuthor`, `dateQuery`, `parent`, `parentIn`, `parentNotIn`, `set` (any `WP_Query` argument), `merge`, `first`, `count`, `exists`, `getParameters` (for debugging). A `null`, `''` or `[]` value to `whereTax()` adds no clause, so you can pass a request value directly.

Inside controllers you can also use `Timber::get_posts([...])`. The demo does this for its front page.

### Dates and an archive of upcoming items

Store a date as a `Y-m-d` string with `type: 'string'`. Meta queries compare it with `type => 'DATE'`, and the order of the strings is the order of the dates. A time goes in `Y-m-d H:i:s` with `type => 'DATETIME'`.

```php
#[AsPostType(name: 'event', singular: 'Event', plural: 'Events', hasArchive: true, rewriteSlug: 'events', supports: ['title', 'editor', 'thumbnail', 'custom-fields'])]
#[AsPostMeta(key: 'start_date', type: 'string', description: 'Start date, Y-m-d')]
final class Event extends Post
{
    public function startDate(): ?string
    {
        $value = $this->meta('start_date');

        return is_string($value) && $value !== '' ? $value : null;
    }
}
```

In Twig, `{% if post.startDate %}{{ post.startDate|date('j F Y') }}{% endif %}`. Timber's `date` filter prints the current date for `null`, so test the value first.

In a controller or provider, the next three events: `Event::query()->whereMeta('start_date', wp_date('Y-m-d'), '>=', 'DATE')->orderByMeta('start_date', 'ASC')->limit(3)->get()`. `wp_date()` gives today in the site time zone.

The post type archive is the main query, so change it in `pre_get_posts`. Set defaults only: keep the `meta_query` that is there, and keep `orderby`, `order` and `posts_per_page` when the visitor or `QueryFiltersHook` set them. Priority 20 runs after `QueryFiltersHook`, which empties a refused `posts_per_page`. The `custom-fields` support lets editors edit the date: see [Editing meta values](#editing-meta-values).

```php
#[AsAction('pre_get_posts', priority: 20)]
public function upcomingEvents(\WP_Query $query): void
{
    if (is_admin() || !$query->is_main_query() || !$query->is_post_type_archive('event')) {
        return;
    }

    // A named clause, joined with AND to the meta_query that is there:
    // added inside it, the clause would follow its relation, which can be OR.
    $metaQuery = [
        'relation' => 'AND',
        'upcoming' => [
            'key' => 'start_date',
            'value' => wp_date('Y-m-d'),
            'compare' => '>=',
            'type' => 'DATE',
        ],
    ];
    $existing = $query->get('meta_query');
    if (is_array($existing) && $existing !== []) {
        $metaQuery[] = $existing;
    }
    $query->set('meta_query', $metaQuery);

    if (!$query->get('orderby')) {
        $query->set('orderby', 'upcoming'); // the named clause
        $query->set('order', $query->get('order') ?: 'ASC'); // soonest first
    }

    if (!$query->get('posts_per_page')) {
        $query->set('posts_per_page', 12);
    }
}
```

With the page cache on, a cached archive keeps a past event until the page `ttl` ends or a content change purges the page.

## `#[AsTaxonomy]`

Put it on a class that extends `Timber\Term`.

```php
use Studiometa\Foehn\Attributes\AsTaxonomy;
use Studiometa\Foehn\Contracts\ConfiguresTaxonomy;
use Studiometa\Foehn\PostTypes\TaxonomyBuilder;
use Timber\Term;

#[AsTaxonomy(
    name: 'project_category',
    singular: 'Series',
    plural: 'Series',
    postTypes: ['project'],
    hierarchical: true,
    showAdminColumn: true,
)]
final class ProjectCategory extends Term implements ConfiguresTaxonomy
{
    public static function configureTaxonomy(TaxonomyBuilder $builder): TaxonomyBuilder
    {
        return $builder->setRewrite(['slug' => 'projects/series', 'with_front' => false]);
    }
}
```

Arguments: `name`, `postTypes` (`[]`), `singular`, `plural`, `public` (`true`), `hierarchical` (`false`), `showInRest` (`true`), `showAdminColumn` (`true`), `rewriteSlug`, `labels`, `rewrite`.

## `#[AsPostMeta]`

Repeatable, on the model class. It calls `register_meta()` for that post type only (the subtype comes from the `#[AsPostType]` on the same class).

```php
#[AsPostType(name: 'product', singular: 'Product', plural: 'Products')]
#[AsPostMeta(key: 'price', type: 'number', description: 'Price in euros')]
#[AsPostMeta(key: 'sku', showInRest: false, sanitize: 'sanitizeSku')]
#[AsPostMeta(key: 'gallery', type: 'integer', single: false)]
final class Product extends Post
{
    public static function sanitizeSku(mixed $value): string
    {
        return strtoupper((string) $value);
    }
}
```

Arguments: `key`, `type` (`string`, `boolean`, `integer`, `number`, `array`, `object`), `single` (`true`), `showInRest` (`true`), `description`, `default`, `objectType` (`post`, `term`, `user`, `comment`), `objectSubtype`, `capability` (`edit_posts`), `sanitize`, `schema`, `control`, `label`, `options`.

Rules:

- `sanitize` is the name of a public static method on the class. Never a closure: discovery items go into the cache through `var_export()`, so a closure fails only where the cache is on.
- `array` and `object` types need an explicit `schema`. Føhn refuses the declaration without one.
- A key that is `single` and in REST binds through core's `core/post-meta` source. You do not need a custom block binding to show a stored value.

```html
<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"core/post-meta","args":{"key":"price"}}}}} -->
<p></p>
<!-- /wp:paragraph -->
```

### Editing meta values

What an editor can use:

- **The Fields meta box**: a key with `control` (`text`, `textarea`, `email`, `url`, `tel`, `number`, `select` with `options`, `checkbox`) gets a native field in a "Fields" meta box on its post type, in the classic and the block editor. `label` is the field label and `description` the help text. A save changes only the keys in the request, checks the nonce and the key's `capability`, and runs the `sanitize` method or the control's sanitiser. An empty field deletes the key. A key without `control` gets no field.

- **REST and the block editor**: WordPress puts `meta` in the REST response of a post type only when the type supports `custom-fields`. Add `'custom-fields'` to `supports`. Without it, the key is registered but the editor cannot read or save it.
- **Custom Fields panel**: with `custom-fields` support, the editor turns on Preferences > General > Advanced > Custom fields. The panel lists keys that do not start with `_`, as text.
- **Block bindings**: a paragraph, heading, button or image bound to the key with `core/post-meta` shows the value on the front end. With `custom-fields` support, the editor also shows the value in the block and saves an edit to the meta. A key starting with `_` or with `showInRest: false` does not bind.
- **ACF**: a field group (the `foehn-acf` skill) gives a real form: date picker, select, repeater. `#[AsPostMeta]` on the same key keeps the REST schema.
- **A custom form**: for anything the controls do not cover, an `add_meta_box()` call in an `#[AsAction('add_meta_boxes')]` method and a `save_post` action.

Scripts and agents write values with `wp post meta update <id> <key> <value>`, or `--meta_input` on `wp post create` (see [Sample content and menus](#sample-content-and-menus-with-wp-cli)). The `sanitize` method runs in both cases.

## Admin list columns and filters

`#[AsAdminColumn]` and `#[AsAdminFilter]` are repeatable, on the model class. They take the post type from `#[AsPostType]` or `#[AsTimberModel]`, or from `postType`. Føhn adds them only in the admin, to the classic list table (`edit.php`).

```php
#[AsPostType(name: 'product', singular: 'Product', plural: 'Products')]
#[AsAdminColumn(key: 'price', label: 'Price', meta: 'price', sortable: true, numeric: true)]
#[AsAdminColumn(key: 'stock', label: 'Stock', render: 'stockColumn', after: 'title')]
#[AsAdminFilter(key: 'color', label: 'All colors', options: ['red' => 'Red', 'blue' => 'Blue'], meta: 'color')]
final class Product extends Post
{
    public static function stockColumn(int $postId): string
    {
        return esc_html((string) get_post_meta($postId, 'stock', true));
    }
}
```

Column arguments: `key`, `label`, `meta`, `render` (`(int $postId): string`, returns HTML that it escaped), `sortable`, `numeric` (sort `meta` as a number), `sort` (`(WP_Query $query, string $order): void`), `after` (the column before it; default: before the date), `postType`.

Filter arguments: `key` (the URL parameter; not a WordPress query var such as `year`), `label` (the "All …" option), `options` (value => label), `meta`, `query` (`(WP_Query $query, string $value): void`; add to `meta_query`, do not replace it), `postType`.

Rules:

- `render`, `sort` and `query` are names of public static methods on the class. Never closures.
- A filter ignores a value that is not one of its `options`.
- A column sorted by `meta` keeps the posts with no value.

## Sample content and menus with WP-CLI

Sample content and menus go in a seeder (see [Seeders](#seeders)): an item created by hand is lost when the database is rebuilt. Use these commands to check what a seeder wrote, or to change one item while you work. Read the project conventions first (`AGENTS.md`).

```bash
wp post create --post_type=event --post_status=publish --post_title='Opening night' \
  --meta_input='{"start_date":"2026-12-04","venue":"Main hall"}' --porcelain   # prints the post ID
wp post meta update 42 start_date 2026-12-05
```

A menu location is not a menu. `#[AsMenu('header')]` declares the location `header`. Editors create menus and assign one to each location. The `wp menu item add-*` commands take a menu (name, slug or ID), not a location: `wp menu item add-custom header …` fails with `Error: Invalid menu.` when no menu is named `header`.

```bash
wp menu list --fields=term_id,slug,locations --format=json   # the menu assigned to each location
wp menu create 'Header' --porcelain                          # only when the location has no menu; prints the ID
wp menu location assign <menu> header
wp menu item add-post <menu> <post-id>
wp menu item add-term <menu> <taxonomy> <term-id>
wp menu item add-custom <menu> 'Events' "$(wp eval 'echo get_post_type_archive_link("event");')"
```

There is no `add-*` command for a post type archive: add its URL with `add-custom`. Twig reads the location: `menus.header.items`.

## Settings pages

An admin screen on the WordPress Settings API, for a few site-wide values. `settings()` declares what is stored and which native field edits each value. Føhn draws the page.

```php
namespace App\Settings;

use Studiometa\Foehn\Attributes\AsSettingsPage;
use Studiometa\Foehn\Contracts\SettingsInterface;
use Studiometa\Foehn\Settings\Setting;

#[AsSettingsPage(
    slug: 'theme-settings',
    title: 'Theme settings',
    parent: 'themes.php',               // default 'options-general.php'; null = top-level menu
)]
final readonly class ThemeSettings implements SettingsInterface
{
    /** @return array<string, Setting> */
    public static function settings(): array
    {
        return [
            'theme_contact_email' => Setting::string(label: 'Contact email', control: 'email'),
            'theme_show_banner' => Setting::bool(label: 'Banner', description: 'Show the banner'),
            'theme_posts_per_archive' => Setting::int(default: 12, label: 'Projects per page', options: [6 => '6', 12 => '12']),
        ];
    }
}
```

- Føhn draws the whole page with native APIs: a `form-table` row for each setting through `add_settings_field()`, the nonce and the submit button. There is no template to write.
- Factories: `Setting::string()`, `Setting::bool()`, `Setting::int()`, `Setting::number()`. Each takes `default`, `label` (the row label; the option name when empty), `description` (help text under the field), `sanitize` (a function name or a public static method on the page class) and `showInRest` (`false`).
- Controls: `string()` takes `control: 'text'|'textarea'|'email'|'url'|'tel'`. `string()` and `int()` take `options` (value => label) for a `<select>`. `bool()` is a checkbox; `int()` and `number()` are number fields. The control also sets the default sanitizer (`sanitize_email`, `esc_url_raw`, `sanitize_textarea_field`; a select keeps one of its options).
- There is no media picker, repeater or conditional field. Use an ACF options page (`foehn-acf`) for those.
- Labels are plain text: `settings()` is cached with discovery, so `__()` there keeps one language.
- Other attribute arguments: `menuTitle`, `capability` (`manage_options`), `icon`, `position`.
- Read values with `Studiometa\Foehn\Settings\Settings::get('theme_show_banner')`, not `get_option()`. `Settings::get()` returns the declared default before the first save, and casts to the declared type (a checkbox is `true` or `false`, not `''` or `'1'`). Also `Settings::has()` and `Settings::all()`.
- Option names are global. Prefix them.
- A change to a declared setting empties the whole page cache.
- The same `settings()` goes in the Customizer with `#[AsCustomizerSection(id: 'theme_contact', title: 'Contact', priority: 30)]` on a class that implements `SettingsInterface`. Føhn adds a native control for each setting, stored as an option, so `Settings::get()` reads it the same way. Use it for values that change how the site looks (contact details, social links). `id: 'title_tagline'` adds the fields to Site Identity, next to the logo.
- Put settings in Twig through a context provider:

```php
return $context->with('show_banner', Settings::get('theme_show_banner'));
```

For repeaters, flexible content or conditional fields, use an ACF options page (the `foehn-acf` skill).

## Seeders

Sample content, menus and the options a site needs to show them go in a seeder, never only in the database. `wp foehn seed` writes them again on an empty or replaced database.

```php
namespace App\Seeders;

use Studiometa\Foehn\Attributes\AsSeeder;
use Studiometa\Foehn\Contracts\SeederInterface;
use Studiometa\Foehn\Seeders\Upsert;

#[AsSeeder(order: 20, description: 'Sample events')]   // order: lower runs first, default 10; ties by class name
final class EventsSeeder implements SeederInterface
{
    public function run(): void
    {
        // Updates the post of this type with this slug, in any status, or creates it (status publish).
        $id = Upsert::post('event', 'spring-fair', [
            'post_title' => 'Spring fair',
        ], [
            'starts_at' => '2026-04-18',
        ]);
    }
}
```

- Create it with `wp foehn make:seeder events --order=20 --description="Sample events"`, then run `wp foehn discovery:clear`.
- `wp foehn seed` runs every seeder by order. `--class=EventsSeeder` runs one (short or full class name). `--dry-run` lists them and runs nothing. `wp foehn inspect seeders` lists them with their order and description. In production, `seed` runs only with `--force`: do not seed a production site unless the user asks for it.
- `run()` must be idempotent: a second run updates the content and creates nothing. Find posts by slug (`Upsert::post()`), attachments by a meta value you write on them, menus by name (delete their items, then add them again). Run `wp foehn seed` twice and check that the counts do not change.
- A seeder that needs content of another seeder finds it again by slug or meta, and has a higher `order`.
- Throw an exception when the seeder cannot do its work. The command stops with exit status 1 and prints the class and the message.
- Without `SeederInterface`, a class with `#[AsSeeder]` is not discovered.
