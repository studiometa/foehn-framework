# Pagination

Føhn gives the pagination of a list of posts as a typed object: the current page, the number of pages, the number of posts, the previous and next links, and the page links with ellipses. It works for the main query and for a custom query, and its links work with the [page cache](/guide/page-cache) and with [section rendering](/guide/section-rendering).

## In Twig

`foehn_pagination()` gives the pagination of the main query:

```twig
{% set pagination = foehn_pagination() %}

{% if pagination.hasPages %}
  <nav aria-label="{{ __('Pagination', 'theme') }}">
    {% if pagination.prev %}
      <a href="{{ pagination.prev.link }}" rel="prev">{{ __('Previous', 'theme') }}</a>
    {% endif %}

    {% for page in pagination.pages %}
      {% if page.isEllipsis %}
        <span aria-hidden="true">{{ page.title }}</span>
      {% elseif page.current %}
        <span aria-current="page">{{ page.title }}</span>
      {% else %}
        <a href="{{ page.link }}">{{ page.title }}</a>
      {% endif %}
    {% endfor %}

    {% if pagination.next %}
      <a href="{{ pagination.next.link }}" rel="next">{{ __('Next', 'theme') }}</a>
    {% endif %}
  </nav>
{% endif %}
```

Give it a query to paginate a custom list. The arguments are named:

```twig
{% set pagination = foehn_pagination(projects) %}
{% set pagination = foehn_pagination(posts, mid_size: 1, end_size: 1) %}
{% set pagination = foehn_pagination(news, page_parameter: 'news-page') %}
{% set pagination = foehn_pagination(news, base_url: '/news/') %}
```

| Argument         | Default | What it does                                                                                                       |
| ---------------- | ------- | ------------------------------------------------------------------------------------------------------------------ |
| `query`          | `null`  | A `WP_Query` or a Timber `PostQuery`. `null` is the main query.                                                    |
| `mid_size`       | `2`     | The pages shown on each side of the current page.                                                                  |
| `end_size`       | `1`     | The pages shown at the start and at the end.                                                                       |
| `page_parameter` | `null`  | A query argument for the page number, such as `news-page`. `null` uses `paged`: `/page/2/` with pretty permalinks. |
| `base_url`       | `null`  | The URL of page 1 of the list, when the list is shown on another page. `null` is the current request.              |

## In PHP

Inject `Studiometa\Foehn\Query\Paginator`. `paginate()` takes the same arguments:

```php
use Studiometa\Foehn\Query\Paginator;

#[AsTemplateController('archive')]
final readonly class ArchiveController implements TemplateControllerInterface
{
    public function __construct(
        private ViewEngineInterface $view,
        private Paginator $paginator,
    ) {}

    public function handle(TemplateContext $context): string
    {
        return $this->view->render('pages/archive', $context->with('pagination', $this->paginator->paginate()));
    }
}
```

## A custom query

`PostQueryBuilder::get()` gives a plain list, which has no page count. `paginate()` gives a Timber `PostQuery` for one page, which you can loop on and paginate:

```php
$projects = Project::query()->whereTax('project_category', $category)->paginate(12);
```

```twig
{% for project in projects %}…{% endfor %}
{% include 'components/pagination.twig' with { pagination: foehn_pagination(projects) } %}
```

`paginate($perPage, $page = null)` reads the current page from the `paged` query var, else from `page`, which WordPress sets on a static front page. Give `$page` to read it from another place, for example a page parameter of the list's own:

```php
$news = News::query()->paginate(6, page: (int) ($_GET['news-page'] ?? 1));
```

```twig
{% set pagination = foehn_pagination(news, page_parameter: 'news-page') %}
```

Use a page parameter of the list's own for a second list on a page. With `paged`, a click on page 2 of the second list would also move the main query to page 2.

## The object

`Studiometa\Foehn\Query\Pagination` has these properties:

| Property     | Type             | Value                                                                        |
| ------------ | ---------------- | ---------------------------------------------------------------------------- |
| `current`    | `int`            | The current page, from 1.                                                    |
| `total`      | `int`            | The number of pages, at least 1.                                             |
| `totalItems` | `int\|null`      | The number of posts on all pages. `null` when the query has `no_found_rows`. |
| `pages`      | `list<PageLink>` | The page links and the ellipses. Empty when there is one page.               |
| `prev`       | `PageLink\|null` | The previous page, or `null` on page 1.                                      |
| `next`       | `PageLink\|null` | The next page, or `null` on the last page.                                   |

`hasPages()` is true when there is more than one page.

A `PageLink` has `number` (`null` for an ellipsis), `link` (`null` for an ellipsis), `title` (the number in the site locale, or `…`) and `current`. `isEllipsis()` tells an ellipsis from a page. When the gap between two shown pages is one page, Føhn shows that page instead of an ellipsis.

The names are the names of Timber's `posts.pagination()`, so most components written for Timber work without a change. The differences:

- `prev` and `next` are `null` when there is no such page, not an empty string.
- An ellipsis has no `link`. A component that prints a link with <code v-pre>href="{{ page.link }}"</code> for each page that is not current must test `page.isEllipsis` first.
- There is no `class` property. Set the classes in the component.

## URLs

The links are absolute URLs on the site's `home_url()` host. Føhn builds them from the current request URI:

- With pretty permalinks, the page number is in the path: `/blog/`, `/blog/page/2/`. The pagination base of the rewrite rules is used (`page`, or a translated one). A permalink structure with no trailing slash gives `/blog/page/2`.
- Without pretty permalinks, or with a `page_parameter`, the page number is in the query string: `?paged=2`, `?news-page=2`.
- Page 1 has no page number.
- The query string keeps the arguments of the request **as they were written**. A filter link `?genre=rock,jazz` stays `?genre=rock,jazz` on page 2. Timber and `get_pagenum_link()` encode it as `?genre=rock%2Cjazz`, which the page cache does not key, so each page after the first was a cache bypass.
- When the page cache is on, the links do not keep its [ignored query arguments](/guide/page-cache) (`utm_source`, `fbclid`…), so a cached page does not give one visitor's campaign parameters to the next visitor.
- The links never keep `foehn_sections`. During a section request, Føhn already removes it from the request URI, so the links in a section response are page URLs.

With the page cache on, a filter argument must be in `cacheQueryArgs` for its pages to be cached, as for page 1. The page number in the path needs nothing. A `page_parameter` must be in `cacheQueryArgs` too, or each page of that list is a cache bypass.

## With section rendering

A [section](/guide/section-rendering) can change pages without a full page load. Every link keeps its real `href`, so the pagination works without JavaScript and for a crawler. The `Fetch` component of `@studiometa/ui` 2 asks for the section of the destination.

Give the section in the `params` option of `Fetch`, not in `src`. `foehn_section_params()` writes the option:

```twig
<a
  href="{{ page.link }}"
  data-component="Fetch"
  data-option-history
  data-option-params="{{ foehn_section_params('posts') }}">
  {{ page.title }}
</a>
```

`params` adds `?foehn_sections=posts` to the request only. The address bar and the history get the page URL, and `Fetch` adds `params` again when back or forward restores an entry. A `src` is a fixed endpoint: `Fetch` replays it as it is on back and forward, so a `src` built from the link (`foehn_section_url('posts', page.link)`) loads that page again instead of the page the browser goes back to. `@studiometa/ui` 2 warns about it with `fetch.src-copy-of-page`.

::: warning Several sections and the page cache
`Fetch` writes `params` with `URLSearchParams`, which encodes a comma as `%2C`: `foehn_sections=list,count` is sent as `foehn_sections=list%2Ccount`, and a filter `?genre=rock,jazz` in the link as `?genre=rock%2Cjazz`. Føhn reads the request correctly, but the page cache does not key a `%`, so the response is not cached. Ask for one section, on links with no comma, for a fragment that comes from the cache.
:::

### Numbered pagination

Put the list and its pagination in one section. `Fetch` replaces the section (`replace` is the default mode), and `history` writes each page in the history:

```twig
{# templates/pages/archive.twig #}
{{ foehn_section('posts', { posts, pagination: foehn_pagination(), pagination_sections: 'posts' }) }}
```

```twig
{# templates/sections/posts.twig #}
<div class="grid">
  {% for post in posts %}
    {% include 'components/card-post.twig' %}
  {% endfor %}
</div>

{% include 'components/pagination.twig' %}
```

The section wrapper has a stable id, `foehn-section-posts`, so the response replaces it. On back and forward, `Fetch` asks for the section of the page the browser goes to, with the same `params`, and replaces it again. The starter's `components/pagination.twig` adds the `Fetch` attributes to each link when `pagination_sections` is set.

### Load more

A "Load more" link adds the next page after the items of the list. One `Fetch` instance has one `mode` for all the regions that it changes, so the link cannot be appended with the items and replaced at the same time. In `append` mode, the new link is added and the old link stays.

Use `replace` mode on a slot instead. Each page of the section ends with a slot that holds the link, and the next page is wrapped in an element with the id of that slot:

```twig
{# templates/sections/archive-posts.twig #}
<div id="archive-posts-after-{{ pagination.current - 1 }}">
  {% for post in posts %}
    {% include 'components/card-post.twig' %}
  {% endfor %}

  <div id="archive-posts-after-{{ pagination.current }}">
    {%- if pagination.next %}
      <a
        href="{{ pagination.next.link }}"
        rel="next"
        data-component="Fetch"
        data-option-params="{{ foehn_section_params('archive-posts') }}"
        data-option-selector="#archive-posts-after-{{ pagination.current }}">
        {{ __('Load more', 'theme') }}
      </a>
    {%- endif -%}
  </div>
</div>
```

A click on the link of page 1 asks for the `archive-posts` section of page 2. Its wrapper is `#archive-posts-after-1`, the id of the slot of page 1, so `Fetch` replaces the slot — the link — with the items of page 2 and the slot of page 2. On the last page the slot is empty, so the link goes away. The `selector` option limits the swap to that slot.

Do not set `history` on a "Load more" link. `Fetch` writes an `append` entry as `replace`, and it restores an entry with the section of one page. So with history, back and forward show the items of one page, not the list that the visitor loaded. Without history:

- The address bar keeps the URL of the page that the visitor opened.
- Back leaves the page, as it does after a click on a button. The browser's back-forward cache can restore the list that the visitor loaded.
- The `href` is still the real next page, for a visitor without JavaScript and for a crawler. A visitor who opens `/page/3/` directly sees page 3 and a link to page 4.

The demo's journal uses this pattern: see `packages/demo/theme/templates/components/load-more.twig`.

## See also

- [Section rendering](/guide/section-rendering)
- [Querying posts](/guide/querying-posts)
- [Query filters](/guide/query-filters)
- [Page cache](/guide/page-cache)
