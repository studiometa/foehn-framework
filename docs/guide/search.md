# Search

`studiometa/foehn-search` is a native search for the search page of a site: typo tolerance and relevance, with no licence and no external service. It uses [Loupe](https://github.com/loupe-php/loupe), a search engine in PHP that stores its index in SQLite files on the server. Templates, pagination and [Facets](/guide/query-filters) stay as they are.

## Installation

```bash
composer require studiometa/foehn-search
```

The package requires the exact version of `studiometa/foehn`. Upgrade the two packages together.

PHP needs these extensions:

| Extension    | Why                                                              |
| ------------ | ---------------------------------------------------------------- |
| `pdo_sqlite` | Loupe stores each index in SQLite. SQLite must be 3.35 or later. |
| `intl`       | Loupe splits text into words, also in languages without spaces.  |

The [Føhn runtime image](/guide/docker-image) has both, with SQLite 3.53.

Loupe is made for fewer than about 50,000 documents. Above that, use a search service.

## Make a post type searchable

Add a class with [`#[AsSearchDocument]`](/api/as-search-document) that implements [`SearchDocumentInterface`](/api/search-document-interface). One class for each post type. It turns one published post into the fields of a search document. `Document::fromPost()` gives the default fields: the title, the excerpt and the content as plain text, the names of the terms of its public taxonomies (not the `language` of Polylang, for example), and the date.

```php
<?php

namespace App\Search;

use Studiometa\Foehn\Search\Attributes\AsSearchDocument;
use Studiometa\Foehn\Search\Contracts\SearchDocumentInterface;
use Studiometa\Foehn\Search\Document;
use WP_Post;

#[AsSearchDocument(postType: 'product')]
final class ProductDocument implements SearchDocumentInterface
{
    public function toDocument(WP_Post $post): ?array
    {
        return [
            ...Document::fromPost($post),
            'reference' => (string) get_post_meta($post->ID, 'reference', true),
        ];
    }
}
```

Return `null` to keep a post out of the index. A class with the attribute that does not implement the interface is ignored. A post that is not published or has a password is never in the index. The index adds `id` and `post_type` itself.

Then build the index:

```bash
wp foehn-search reindex
```

Run it after the first install, and after a change of a document class or of `searchableAttributes`. The command is `wp foehn-search reindex`, because the commands of a package go under the name of the package (see [Command Namespace](/guide/custom-cli-commands#command-namespace)).

## Index updates

The index follows the content. A post is indexed again when it is saved, trashed, restored, published, deleted, or when its terms change, and the posts of a term are indexed again when the term is renamed or deleted.

The ids of one request are indexed once, at `shutdown`, through an `#[AsJob]` job when [Action Scheduler](/guide/cron) is installed. Without Action Scheduler, the request indexes them itself.

## The search page

With `?s=`, the index does the text match only. It gives every matching id, the most relevant first, and the main query gets them as `post__in`, ordered by `post__in`. WordPress then does what it does on any archive:

- the taxonomy filters of the URL, such as `?s=bread&category_name=news`, and the [query filters](/guide/query-filters);
- the pages;
- the counts of [`Facets`](/guide/query-filters#facets), each facet counted with its own filter lifted.

The index gives every result: there is no cap below `maxResults` (50,000, the size Loupe is made for). `Facets` stops counting above 2,000 results, as on any archive.

The language is not a filter of WordPress here. Each language has its own index, and the ids come from the index of the current language. So the query removes the `lang` query var and the `language` clause of the tax query that Polylang adds: they would drop the posts of the post types that Polylang does not translate, which have no language. See [Languages](#languages).

The query also gets the query var `SearchQuery::QUERY_VAR` (`foehn_search`) set to `true`. It marks a query whose text match the index did, so WordPress does not add its own `LIKE` search, and it stays on the copies of the query that `Facets` makes. Read it to know if the index answered a query: `$query->get(SearchQuery::QUERY_VAR) === true`.

An empty search (`?s=`) gives no result, not every post.

Without a post type in the URL, the search covers the searchable post types. With `?post_type=product`, it covers that type only.

The search page stays outside the [page cache](/guide/page-cache): a search is a bypass.

## Results grouped by post type

`SearchGroups` gives the results of each post type: the number of results after the filters, the most relevant posts, and the URL of the search limited to that post type, for a "see all" link. The groups are in the order of their most relevant result.

```php
use Studiometa\Foehn\Search\Query\SearchGroups;

use function Tempest\Container\get;

$context['groups'] = get(SearchGroups::class)->for(perGroup: 3);
```

```twig
{% for group in groups %}
  <section>
    <h2>{{ group.label }} ({{ group.count }})</h2>
    {% for post in group.posts %}
      <a href="{{ fn('get_permalink', post) }}">{{ post.post_title }}</a>
    {% endfor %}
    <a href="{{ group.url }}">See all</a>
  </section>
{% endfor %}
```

## One post type

`SearchQuery::idsOf()` gives the ids of the posts of one post type that match a search, in the index of the current language, the most relevant first. It gives `null` when the post type has no search document. Use it for a search of one post type outside the search page, as the [place locator](/guide/places#with-foehn-search) does.

```php
use Studiometa\Foehn\Search\Query\SearchQuery;

use function Tempest\Container\get;

$ids = get(SearchQuery::class)->idsOf('product', 'sourdouhg'); // [12, 7], or null
```

`SearchIndex::ids(string $language, string $query, ?string $postType = null)` is the method under it. It gives every matching id of one index, the most relevant first, on all the pages of the result. An empty query gives `[]`. With a post type, it gives only the posts of that post type. It does not check that the post type has a search document.

```php
use Studiometa\Foehn\Search\SearchIndex;

$ids = get(SearchIndex::class)->ids('fr', 'pain', 'product');
```

## Suggestions

`GET /wp-json/foehn-search/v1/suggestions?q=brea` gives the best matches while a visitor types:

```json
[{ "id": 12, "title": "Bread", "type": "post", "url": "https://example.com/bread/" }]
```

| Parameter   | Value                                                                                                                       |
| ----------- | --------------------------------------------------------------------------------------------------------------------------- |
| `q`         | The text the visitor typed. Required.                                                                                       |
| `lang`      | The language. Without it, or with a language the site does not have, the current language is used.                          |
| `post_type` | One searchable post type: the suggestions are only posts of this type. A post type without a search document gives a `400`. |

The response has `Cache-Control: public, max-age=300`. It depends on the URL only, so a shared cache keys it on the URL with its parameters. A `400` response has no such header.

### Suggestions of one post type

`SuggestionsEndpoint::url(string $postType)` gives the suggestions URL of one post type, with `post_type` and the current language: `https://example.com/wp-json/foehn-search/v1/suggestions?post_type=product&lang=en`. It gives `null` when the post type has no search document. The language is in the URL, so a shared cache does not give the suggestions of one language to a page of another.

A package or a theme that must not require `foehn-search` reads the same URL through a filter. Without `foehn-search`, or when the post type has no search document, the value stays `null`:

```php
$url = apply_filters('foehn/search/suggestions_url', null, 'product');
```

The [place locator](/guide/places#suggestions) uses this filter for its suggestions.

## Languages

Each language has its own index, set to that language only. A short query has too few words for Loupe to find its language, and a query stemmed in the wrong language loses results. The languages come from the [`Multilingual` contract](/guide/multilingual#the-multilingual-contract). A post goes into the index of its language. The search page and the suggestions read the index of the current language.

On a site with one language, the language is the one of the site locale.

## Configuration

```php
// app/search.config.php
use Studiometa\Foehn\Search\Config\SearchConfig;

return new SearchConfig(
    searchableAttributes: ['title', 'reference', 'terms', 'excerpt', 'content'],
);
```

Each option, with its default, is on the [`SearchConfig`](/api/search-config) page.

The default directory is beside the web root, so the web server does not serve it. Add `/storage/` to `.gitignore`. The directory must be writable by PHP and must survive a deploy: on a container host, put it on a volume, and run `wp foehn-search reindex` when the volume is new.

## Limits

- **One machine.** Each machine has its own index files. On a host with several machines, such as several Fly machines, a save updates the index of one machine only. This version supports one machine.
- **Large result sets.** `post__in` with many thousands of ids makes the main query and the facet counts slower. Above about 10,000 results, counting in Loupe would be faster; this version does not do it.
