<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Query;

use InvalidArgumentException;
use Studiometa\Foehn\Config\PageCacheConfig;
use Studiometa\Foehn\Helpers\WP;
use Timber\PostQuery;
use WP_Query;

/**
 * Builds the {@see Pagination} of the main query or of a custom query.
 *
 * ```php
 * public function __construct(private Paginator $paginator) {}
 *
 * $context->with('pagination', $this->paginator->paginate());          // main query
 * $context->with('pagination', $this->paginator->paginate($projects)); // a PostQuery
 * ```
 *
 * The page links are built from the current request URI. They keep its query string as
 * written, without `paged`, without `foehn_sections`, and without the arguments the page
 * cache ignores when it is on (`utm_source`…), so cached HTML never carries one visitor's
 * campaign parameters to the next one.
 */
final readonly class Paginator
{
    public function __construct(
        private PageCacheConfig $pageCache,
    ) {}

    /**
     * @param mixed $query The query to paginate: a `WP_Query`, a Timber `PostQuery`, or null
     *                     for the main query. Anything else throws, because it has no page
     *                     count.
     * @param int $midSize Pages shown on each side of the current page.
     * @param int $endSize Pages shown at the start and at the end.
     * @param string|null $pageParameter A query argument of the list's own, such as `pg`,
     *                                   for a second list on a page. Null uses `paged`, in
     *                                   the path with pretty permalinks.
     * @param string|null $baseUrl The URL of page 1, when the list is shown on another
     *                             page than its own. Null is the current request.
     */
    public function paginate(
        mixed $query = null,
        int $midSize = 2,
        int $endSize = 1,
        ?string $pageParameter = null,
        ?string $baseUrl = null,
    ): Pagination {
        $wpQuery = self::wpQuery($query);
        $structure = get_option('permalink_structure', '');
        $structure = is_string($structure) ? $structure : '';
        $countsRows = !$wpQuery->get('no_found_rows', false);

        $urls = PageUrls::fromUri(
            uri: $baseUrl ?? (string) ($_SERVER['REQUEST_URI'] ?? '/'),
            origin: self::origin(),
            pageParameter: $pageParameter,
            pretty: $structure !== '',
            paginationBase: WP::rewrite()->pagination_base ?? 'page',
            trailingSlash: $structure === '' || str_ends_with($structure, '/'),
            dropped: $this->droppedArgs(),
        );

        return Pagination::build(
            current: (int) $wpQuery->get('paged', 0),
            total: (int) $wpQuery->max_num_pages,
            totalItems: $countsRows ? (int) $wpQuery->found_posts : null,
            urls: $urls,
            midSize: $midSize,
            endSize: $endSize,
        );
    }

    private static function wpQuery(mixed $query): WP_Query
    {
        if ($query === null) {
            return WP::query();
        }

        if ($query instanceof WP_Query) {
            return $query;
        }

        $inner = $query instanceof PostQuery ? $query->query() : null;

        if ($inner instanceof WP_Query) {
            return $inner;
        }

        throw new InvalidArgumentException(sprintf(
            'Pagination needs a WP_Query or a Timber PostQuery, %s given. Use PostQueryBuilder::paginate() rather than get() for a custom query.',
            get_debug_type($query),
        ));
    }

    /**
     * The scheme and host of the site, so the links are absolute, as Timber's are.
     */
    private static function origin(): string
    {
        return PageUrls::origin(home_url('/')) ?? '';
    }

    /**
     * @return list<string>
     */
    private function droppedArgs(): array
    {
        if (!$this->pageCache->enabled || !$this->pageCache->allowsEnvironment()) {
            return [];
        }

        return array_values($this->pageCache->getIgnoredQueryArgs());
    }
}
