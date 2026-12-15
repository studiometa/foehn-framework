<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Query;

/**
 * The pages of a list of posts, ready for a pagination component.
 *
 * Get one from {@see Paginator} in PHP or from `foehn_pagination()` in Twig. The
 * property names follow Timber's pagination (`current`, `total`, `pages`, `prev`,
 * `next`), so a component written for `posts.pagination()` keeps working. What differs:
 *
 * - An ellipsis is a {@see PageLink} with no `link`; test it with `page.isEllipsis`.
 * - `prev` and `next` are null when there is no such page, not an empty string.
 * - `totalItems` gives the number of posts, or null when the query did not count them
 *   (`no_found_rows`).
 * - The links keep the query string as it was written, so a filter URL stays a URL the
 *   page cache keys. See {@see PageUrls}.
 */
final readonly class Pagination
{
    /**
     * @param int $current The page being looked at, from 1.
     * @param int $total The number of pages, at least 1.
     * @param int|null $totalItems The number of posts on all pages, or null when unknown.
     * @param list<PageLink> $pages The page links and ellipses. Empty when there is one page.
     */
    public function __construct(
        public int $current,
        public int $total,
        public ?int $totalItems,
        public array $pages,
        public ?PageLink $prev,
        public ?PageLink $next,
    ) {}

    /**
     * @param int $midSize Pages shown on each side of the current page.
     * @param int $endSize Pages shown at the start and at the end.
     */
    public static function build(
        int $current,
        int $total,
        ?int $totalItems,
        PageUrls $urls,
        int $midSize = 2,
        int $endSize = 1,
    ): self {
        $current = max(1, $current);
        $total = max(1, $total);

        $prev = $current > 1 ? PageLink::page(min($current - 1, $total), $urls->url(min($current - 1, $total))) : null;
        $next = $current < $total ? PageLink::page($current + 1, $urls->url($current + 1)) : null;

        return new self(
            $current,
            $total,
            $totalItems,
            self::pages($current, $total, $urls, max(0, $midSize), max(0, $endSize)),
            $prev,
            $next,
        );
    }

    /**
     * Whether there is more than one page, so a component has something to show.
     */
    public function hasPages(): bool
    {
        return $this->total > 1;
    }

    /**
     * @return list<PageLink>
     */
    private static function pages(int $current, int $total, PageUrls $urls, int $midSize, int $endSize): array
    {
        if ($total < 2) {
            return [];
        }

        $shown = [];

        for ($n = 1; $n <= $total; $n++) {
            $shown[$n] = $n <= $endSize || $n > ($total - $endSize) || abs($n - $current) <= $midSize;
        }

        // An ellipsis for one page hides nothing and takes the same room: show the page.
        for ($n = 2; $n < $total; $n++) {
            if (!(!$shown[$n] && $shown[$n - 1] && $shown[$n + 1])) {
                continue;
            }

            $shown[$n] = true;
        }

        $pages = [];
        $gap = false;

        foreach ($shown as $n => $isShown) {
            if (!$isShown) {
                $gap = true;

                continue;
            }

            if ($gap) {
                $pages[] = PageLink::ellipsis();
                $gap = false;
            }

            $pages[] = PageLink::page($n, $urls->url($n), $n === $current);
        }

        if ($gap) {
            $pages[] = PageLink::ellipsis();
        }

        return $pages;
    }
}
