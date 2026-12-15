# Views

Template controllers, `TemplateContext`, context providers, DTOs, sections and the Twig functions Føhn adds.

Docs: [Template controllers](https://studiometa.github.io/foehn-framework/guide/template-controllers.md), [Context providers](https://studiometa.github.io/foehn-framework/guide/context-providers.md), [Arrayable DTOs](https://studiometa.github.io/foehn-framework/guide/arrayable-dtos.md), [Section rendering](https://studiometa.github.io/foehn-framework/guide/section-rendering.md), [Twig extensions](https://studiometa.github.io/foehn-framework/guide/twig-extensions.md).

## Request flow

1. On `template_include`, Føhn computes one template name for the request, in this order: `404`, `search`, `front-page`, `home`; for a singular request `single-{type}-{slug}`, `single-{type}`, `single` (a post of type `post` gets `single-post` too), `page-{slug}`, `page-{id}`, `page`, `attachment`, `singular`; for an archive `archive-{type}` (post type archive), `category-{slug}`, `category`, `tag-{slug}`, `tag`, `taxonomy-{tax}-{term}`, `taxonomy-{tax}`, `taxonomy`, `author`, `date`, `archive`; else `index`. The slug, id and term variants (`single-{type}-{slug}`, `single-{type}`, `page-{slug}`, `page-{id}`, `category-{slug}`, `tag-{slug}`, `taxonomy-{tax}-{term}`, `taxonomy-{tax}`) are used only when a controller declares them (exactly or through a wildcard); otherwise the next, more general name is used. The other names are used as they are, even when no controller declares them: a post type archive is always `archive-{type}`, so `archive` alone does not cover it (declare `archive-*`).
2. Føhn takes the controller that declares that exact name. If there is none, it tries the wildcards (`single-*`) in `priority` order and takes the first that matches. When several controllers declare the same name or wildcard, the lowest `priority` wins, and on a tie the one discovered last. Declare each exact name in one controller only.
3. Føhn builds a `TemplateContext` from `Timber::context()`. The controller's `handle()` returns HTML, which Føhn prints, or `null` to let WordPress load its own template.
4. Each `ViewEngineInterface::render()` call runs the context providers that match **the template name given to `render()`** (for example `pages/single`), in `priority` order, lowest first.

## `#[AsTemplateController]`

```php
#[AsTemplateController(['archive', 'archive-*', 'category', 'category-*', 'tag', 'tag-*', 'taxonomy', 'taxonomy-*', 'author', 'date'])]
final readonly class ArchiveController implements TemplateControllerInterface
{
    public function __construct(
        private ViewEngineInterface $view,
    ) {}

    public function handle(TemplateContext $context): string
    {
        if ($context->posts && method_exists($context->posts, 'pagination')) {
            $context = $context->with('pagination', $context->posts->pagination(['mid_size' => 2, 'end_size' => 1]));
        }

        $context = $context
            ->with('archive_title', get_the_archive_title())
            ->with('archive_description', get_the_archive_description());

        // get_queried_object()->name, not get_query_var('post_type'): the query var
        // can be an array, which interpolates to "Array".
        $templates = match (true) {
            is_post_type_archive() => ['pages/archive-' . (get_queried_object()->name ?? ''), 'pages/archive'],
            is_category() => ['pages/category', 'pages/archive'],
            is_tag() => ['pages/tag', 'pages/archive'],
            default => ['pages/archive'],
        };

        return $this->view->renderFirst($templates, $context);
    }
}
```

The starter's `ArchiveController` also declares `front-page` and `home`, and declares `tax-*` instead of `taxonomy` and `taxonomy-*`. If you add a `FrontPageController` for `front-page` or `home`, remove those names from the archive controller.

`archive` does not cover every archive. A custom taxonomy term page resolves to `taxonomy` (or `taxonomy-{tax}…` when declared), an author page to `author`, a date archive to `date`. The pattern `tax-*` matches none of these names. To render custom taxonomy, author and date archives through the archive controller, add `'taxonomy'`, `'taxonomy-*'`, `'author'` and `'date'` to its templates. A request with no matching controller falls back to WordPress and the theme's `index.php`.

Password-protected posts: test `post_password_required($post->ID)` first and `render('pages/password', $context)`. The starter and the demo ship `templates/pages/password.twig`, which prints `{{ function('get_the_password_form', post.ID) }}` inside the base layout. A controller that takes over `single` or `page` must do this itself: Timber's `post.content` returns the full content of a protected post unless the `timber/post/content/show_password_form_for_protected` filter returns `true`, so falling back to the normal template (for example `renderFirst(['pages/password', 'pages/page'])`) prints the content the password guards. `render()` throws `ViewRenderingFailed` (a `RuntimeException`) when the template file is missing, and the request fails with a 500; the message lists the directories searched and the file to create. Timber builds `post.excerpt` from the full content too, so a listing must test `{% if not post.password_required and post.excerpt %}` before it prints an excerpt. See [Password-protected posts](https://studiometa.github.io/foehn-framework/guide/template-controllers.md#password-protected-posts).

### Generic controllers

The starter and the demo ship one `SingleController` (`single`, `single-*`) and one `ArchiveController` (`archive`, `archive-*`, …) for every post type. Each calls `renderFirst()` with a list that starts with the most specific view:

| Request                       | Views tried, first that exists wins                               |
| ----------------------------- | ----------------------------------------------------------------- |
| a single `event`              | `pages/single-event-<slug>`, `pages/single-event`, `pages/single` |
| the `event` post type archive | `pages/archive-event`, `pages/archive`                            |
| a category, a tag             | `pages/category` or `pages/tag`, then `pages/archive`             |

A custom taxonomy term page resolves to `taxonomy`, which neither controller declares: `tax-*` matches no name (see above).

So a new post type needs no controller: create `templates/pages/single-event.twig` and `templates/pages/archive-event.twig`, which extend `layouts/base.twig` like the other files in `pages/`. Without them, the generic views render the new type. The single view receives the post as `post` (an `Event` when the model is registered), the archive the posts as `posts` and `pagination`, `archive_title`, `archive_description`. Data for one type goes in a provider on that view: `#[AsContextProvider('pages/single-event')]`. Write a controller of its own (`#[AsTemplateController('single-event')]`) only when the type needs a different flow. These controllers are project code: read the project's copy, it can differ.

## `TemplateContext`

`Studiometa\Foehn\Views\TemplateContext` is a `final readonly` class.

| Member                                                  | Returns                                                         |
| ------------------------------------------------------- | --------------------------------------------------------------- |
| `$context->post`                                        | `?Timber\Post`                                                  |
| `$context->posts`                                       | `?Timber\PostCollectionInterface`                               |
| `$context->site`                                        | `Timber\Site`                                                   |
| `$context->user`                                        | `?Timber\User` (`null` for a visitor, never `false`)            |
| `post(Project::class)`                                  | the post when it is an instance of that class, else `null`      |
| `posts(Project::class)`                                 | the collection when its posts are of that class, else `null`    |
| `get('key', $default)`, `has('key')`, `$context['key']` | other keys (from Timber, providers, `with()`)                   |
| `with('key', $value)`                                   | a new context with one key set                                  |
| `merge([...])` or `merge($dto)`                         | a new context with several keys                                 |
| `withDto($dto)`                                         | a new context with the DTO's keys, and the DTO kept for `dto()` |
| `dto(Foo::class)`                                       | the DTO added with `withDto()`, or `null`                       |
| `toArray()`                                             | the flat array Twig receives                                    |

The context is immutable. Always assign the result: `$context = $context->with(...)`.

## `ViewEngineInterface`

Inject `Studiometa\Foehn\Contracts\ViewEngineInterface` (implemented by `TimberViewEngine`).

- `render(string $template, array|object $context = [])`: the name has no `.twig` extension and is relative to `templates/`. It throws when the template does not exist.
- `renderFirst(array $templates, array|object $context = [])`: the first template that exists.
- `exists(string $template)`.
- `share(string $key, mixed $value)`: a value for every later render.

The context can be an array, a `TemplateContext` or an `Arrayable` DTO.

## `#[AsContextProvider]`

```php
#[AsContextProvider(['pages/single', 'pages/single-*'], priority: 20)]
final readonly class RelatedProjectsProvider implements ContextProviderInterface
{
    public function provide(TemplateContext $context): TemplateContext
    {
        $project = $context->post(Project::class);

        if ($project === null) {
            return $context;
        }

        return $context->with('related', Project::query()->limit(3)->exclude($project->ID)->get());
    }
}
```

- The patterns match the template name passed to `render()` or `renderFirst()`, not the WordPress hierarchy name. In the starter layout that is `pages/single`, `pages/archive`, `sections/posts`, `blocks/hero`. `*` matches any characters, `/` included, so `'*'` runs for every render, blocks and sections too.
- A provider for `'single'` does not run when the controller renders `pages/single`. This is the most common reason a provider "does nothing".
- `wp foehn inspect templates views --format=json` gives the controller of each WordPress template with a URL that renders it (`url`, or `noUrl` with the reason), and each Twig file with the providers that match it. Both give the context keys known without rendering, once per controller or provider; `views.everyView` lists the providers on `*`, which match every view. When two controllers claim the same template, the lowest `priority` wins.
- Use a context provider for data many templates share. Use a controller for data one page owns, and to choose the template.
- `menus` is filled by `#[AsMenu]`. Read `menus.header.items` in Twig.

## JSON-LD

```php
#[AsJsonLd(postType: 'event')]
final class EventJsonLd implements JsonLdProviderInterface
{
    public function nodes(WP_Post $post): array
    {
        $url = get_permalink($post);

        return [Schema::event()->identifier($url . '#event')->name(get_the_title($post))->url($url)];
    }
}
```

- `#[AsJsonLd]` gives the schema.org nodes of the single pages of its post types. A node is an array, a `JsonSerializable` object (a `spatie/schema-org` type) or an object with `toArray()`. Give each node a stable `@id`: the permalink and a fragment.
- With the Schema module of Rank Math on, the nodes go in the graph of Rank Math (`rank_math/json_ld`). Else Føhn prints one `<script type="application/ld+json" class="foehn-json-ld">` in `<head>`. Rank Math's `WebPage` is `<permalink>#webpage`, its `Organization` is `<home URL>/#organization`.
- A block adds a node with `Studiometa\Foehn\JsonLd\JsonLd::add($node)` when it renders. These nodes go in a second script on `wp_footer`, with or without Rank Math.

## DTOs

A DTO is a `final readonly` class that implements `Studiometa\Foehn\Contracts\Arrayable` and uses `Studiometa\Foehn\Concerns\HasToArray`. `toArray()` gives its public properties with camelCase names converted to snake_case keys (`backgroundImage` becomes `background_image`). Nested `Arrayable` values are converted too.

```php
namespace App\Data;

use Studiometa\Foehn\Concerns\HasToArray;
use Studiometa\Foehn\Contracts\Arrayable;
use Studiometa\Foehn\Data\ImageData;
use Studiometa\Foehn\Data\LinkData;

final readonly class HeroContext implements Arrayable
{
    use HasToArray;

    public function __construct(
        public string $title,
        public ?string $subtitle = null,
        public ?ImageData $background = null,   // {{ background.src }}, {{ background.alt }}
        public ?LinkData $cta = null,           // {{ cta.url }}, {{ cta.title }}, {{ cta.target }}
        public string $height = 'medium',
    ) {}
}
```

Built-in DTOs in `Studiometa\Foehn\Data`:

- `ImageData(id, src, alt, width, height)`, and `ImageData::fromAttachmentId(?int $id, string $size = 'large')`, which returns `null` for a missing attachment.
- `LinkData(url, title, target)`.
- `SpacingData`.

`LinkData::fromAcf()` and `SpacingData::fromAcf()` read ACF field values. See the `foehn-acf` skill.

## Sections

A section is a named region of a normal page that Føhn can render alone. Declare it in the page template:

```twig
{# templates/pages/archive.twig #}
{{ foehn_section('posts', { posts, pagination }) }}
```

This renders `templates/sections/posts.twig` inside `<div id="foehn-section-posts" data-foehn-section="posts">`. The same URL with `?foehn_sections=posts` (up to five names, comma-separated) runs the same query, controller and page template, and returns only the selected wrappers as HTML.

- `foehn_section(name, context = {}, lazy: false)`: the explicit context is merged over the active Twig context. Pass loop values (`post`, `posts`, `pagination`) explicitly. Do not read WordPress loop globals such as `get_the_ID()` in a section.
- `foehn_section_params('posts')`: the `params` option of a `Fetch` link or form (`data-option-params`). Keep the normal URL in `href` or `action`. Use it, not `src`, on an element with `data-option-history`: `Fetch` replays a `src` as it is on back and forward, so a `src` built from the destination loads the wrong page (`fetch.src-copy-of-page`). `params` encodes a comma as `%2C`; the page cache keys the decoded value, so the PHP drop-in serves it from the same file (nginx declines it).
- `foehn_section_url('posts')` or `foehn_section_url('list,count', url)`: the URL that returns those sections, for `data-option-src` on an element with no destination of its own (a button) or with no history.
- Pagination: `foehn_pagination()` (main query) or `foehn_pagination(query, mid_size: 1, page_parameter: 'news-page')` gives `Query\Pagination` (`current`, `total`, `totalItems`, `pages`, `prev`, `next`, `hasPages()`); in PHP, inject `Query\Paginator`. `PostQueryBuilder::paginate($perPage)` gives a paginable `PostQuery`. The links keep the query string as written, without `foehn_sections` and the ignored args of the page cache. Numbered pagination in a section: `Fetch` with `data-option-history` and `params`, default `replace` mode. "Load more": no history, `replace` mode on a slot — see `docs/guide/pagination.md`.
- A section request accepts `GET`, `HEAD` and `POST` (other methods get `405`). A form posts to its own section with `method="post"`, the page URL in `action` and `foehn_section_url()` in `data-option-src`; the controller reads `$_POST` as for the full page. `foehn_sections` comes from the query string only. Before the controller runs, Føhn refuses a `POST` from another origin with `403` (`Sec-Fetch-Site` must be `same-origin` or `none`; else the `Origin` host and port must be the request `Host`), so the form needs no nonce and the page stays cached. Answer a validation error with `200` and the form again, and do not redirect on a section `POST` (`SectionRequest::isSelected()`): `fetch()` follows the redirect.
- `lazy: true` outputs a placeholder that mounts `Defer` of `@studiometa/ui` 2.0 and loads the section after the page. `@studiometa/ui/autoload` registers `Defer`.
- Names: lowercase letters, numbers and single hyphens, 64 characters at most. Sections cannot be nested.
- The page cache stores section responses with the same rules as pages.

## Twig functions and filters

| Name                                                                                                                                                    | Source                    | Use                                                                                                                                                              |
| ------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `foehn_section()`, `foehn_section_url()`, `foehn_section_params()`                                                                                      | `SectionExtension`        | Sections                                                                                                                                                         |
| `image_url(image, { w, h, fit, fm })`                                                                                                                   | `ImageExtension`          | Transformed image URL. Returns the source URL when no transformer is configured, or for a type it does not support (SVG, GIF).                                   |
| `image_sources(image, { widths, sizes, fm, crop, cover })`                                                                                              | `ImageExtension`          | `src`, `srcset` and `sizes` for an eager (LCP) image. `srcset` and `sizes` are `false` for an unsupported type.                                                  |
| `figure_glide_attr(image, { fit, fm })`                                                                                                                 | `ImageExtension`          | `attr` of `@ui/Figure/Figure.twig` that mounts `FigureGlide` of `@studiometa/ui` on a lazy image, with the grid of `GlideConfig`. Empty for an unsupported type. |
| `html_classes()`, `html_styles()`, `html_attributes()`, `{% html_element %}`                                                                            | `studiometa/twig-toolkit` | HTML attribute helpers                                                                                                                                           |
| `wp_interactive`, `wp_context`, `wp_directive`, `wp_bind`, `wp_on`, `wp_class`, `wp_text`                                                               | `InteractivityExtension`  | Interactivity API directives                                                                                                                                     |
| `wp_block_start`, `wp_block_end`, `wp_block`                                                                                                            | `BlockMarkupExtension`    | Block comment markup in patterns                                                                                                                                 |
| `query_get`, `query_has`, `query_contains`, `query_all`, `query_url`, `query_url_without`, `query_url_toggle`, `query_url_clear`, `query_hidden_inputs` | `QueryExtension`          | Filter UIs from the URL query                                                                                                                                    |
| `facet(taxonomy)`                                                                                                                                       | `FacetExtension`          | Filter options for a taxonomy (a list of `FacetOption`)                                                                                                          |
| `breadcrumbs()`                                                                                                                                         | `BreadcrumbsExtension`    | Breadcrumb trail as `{label, url}` items, from Rank Math. Empty when it is off                                                                                   |
| `video_embed`, `video_id`, `video_platform`, `video_is_supported` (functions and filters)                                                               | `VideoEmbedExtension`     | YouTube and Vimeo embed URLs                                                                                                                                     |

Timber's own functions stay available: `function('wp_head')`, `post.thumbnail.src('large')`, `post.terms('category')`, and so on.

To add your own functions or filters, see `#[AsTwigExtension]` in [routes-and-commands.md](routes-and-commands.md).

## Template folders

The starter uses `layouts/`, `pages/`, `components/`, `sections/` and `blocks/` under `templates/`. Page templates extend `layouts/base.twig` and fill `{% block content %}`. To use a different root, return `new TimberConfig(templatesDir: ['views'])` from `app/timber.config.php`.
