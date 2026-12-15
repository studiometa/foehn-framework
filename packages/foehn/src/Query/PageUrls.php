<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Query;

use Studiometa\Foehn\Views\Sections\SectionRequest;

/**
 * The URL of each page of a list, built from the URL of one of its pages.
 *
 * Built from the raw request URI rather than with `get_pagenum_link()` or
 * `add_query_arg()`, because both decode and encode the query string again: a filter
 * link `?genre=rock,jazz` comes back as `?genre=rock%2Cjazz`, which the page cache does
 * not key, so every page after the first would be a cache bypass. Here, the arguments
 * the list keeps are copied as they were written.
 *
 * Two ways to carry the page number:
 *
 * - **In the path**, `/blog/page/2/`, with pretty permalinks and the `paged` query var.
 *   This is what WordPress does for the main query.
 * - **In the query string**, `?paged=2` without pretty permalinks, or `?{name}=2` with
 *   a page parameter of the list's own — for a second list on a page, whose page number
 *   must not move the main query.
 *
 * Page 1 carries no page number at all, so it has one URL only.
 */
final readonly class PageUrls
{
    /**
     * @param string $origin The scheme and host, such as `https://example.com`, or `''`.
     * @param string $path The path of page 1.
     * @param list<string> $pairs The raw `name=value` pairs every page keeps.
     */
    public function __construct(
        private string $origin,
        private string $path,
        private array $pairs,
        private ?string $pageParameter = null,
        private bool $pretty = true,
        private string $paginationBase = 'page',
        private bool $trailingSlash = true,
    ) {}

    /**
     * @param string $uri A path with its query string, such as the request URI, or an
     *                    absolute URL. An absolute URL gives its own origin.
     * @param list<string> $dropped Query arguments the page URLs do not keep, such as
     *                              the ones the page cache ignores.
     */
    public static function fromUri(
        string $uri,
        string $origin = '',
        ?string $pageParameter = null,
        bool $pretty = true,
        string $paginationBase = 'page',
        bool $trailingSlash = true,
        array $dropped = [],
    ): self {
        $uri = preg_replace('/[\x00-\x20\x7F]/', '', str_replace('\\', '/', $uri)) ?? '';
        // Percent-encoded, so a link is safe in an HTML attribute whether Twig escapes it
        // or not — Timber turns autoescaping off by default. A browser sends these
        // encoded already; only a hand-made request has them raw. The comma and the
        // ampersand are left alone: the page cache keys the comma as it is written.
        $uri = strtr($uri, ['"' => '%22', "'" => '%27', '<' => '%3C', '>' => '%3E', '`' => '%60']);
        $parts = parse_url(explode('#', $uri, 2)[0]);
        $parts = is_array($parts) ? $parts : [];
        $origin = self::origin($uri) ?? $origin;
        $path = '/' . ltrim($parts['path'] ?? '/', '/');

        if ($pretty && $pageParameter === null) {
            $path = preg_replace('#/' . preg_quote($paginationBase, '#') . '/\d+(/?)$#', '$1', $path) ?? $path;
            $path = $path === '' ? '/' : $path;
        }

        // The section parameter too: a page link is a page URL. During a section request
        // Føhn already hides it from the request URI, so this only guards a URI that a
        // caller gave.
        $dropped = [...$dropped, $pageParameter ?? 'paged', SectionRequest::PARAMETER];
        $pairs = array_values(array_filter(explode('&', $parts['query'] ?? ''), static function (string $pair) use (
            $dropped,
        ): bool {
            $name = explode('=', $pair, 2)[0];

            return $pair !== '' && !in_array($name, $dropped, true);
        }));

        return new self($origin, $path, $pairs, $pageParameter, $pretty, $paginationBase, $trailingSlash);
    }

    /**
     * The scheme, host and port of an absolute URL, or null for a path.
     */
    public static function origin(string $url): ?string
    {
        $parts = parse_url($url);
        $scheme = is_array($parts) ? $parts['scheme'] ?? null : null;
        $host = is_array($parts) ? $parts['host'] ?? null : null;

        if ($scheme === null || $host === null) {
            return null;
        }

        $port = $parts['port'] ?? null;

        return $scheme . '://' . $host . ($port === null ? '' : ':' . $port);
    }

    public function url(int $page): string
    {
        $path = $this->path;
        $pairs = $this->pairs;
        $inPath = $this->pretty && $this->pageParameter === null;

        if ($page > 1 && $inPath) {
            $path = rtrim($path, '/') . '/' . $this->paginationBase . '/' . $page . ($this->trailingSlash ? '/' : '');
        }

        if ($page > 1 && !$inPath) {
            $pairs[] = ($this->pageParameter ?? 'paged') . '=' . $page;
        }

        return $this->origin . $path . ($pairs === [] ? '' : '?' . implode('&', $pairs));
    }
}
