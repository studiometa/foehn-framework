<?php

namespace App\View\Composers;

use Roots\Acorn\View\Composer;

/**
 * The pagination of the main query, as Timber\Pagination builds it with
 * `mid_size: 2, end_size: 1`. Starter: components/pagination.twig.
 */
class Pagination extends Composer
{
    /**
     * List of views served by this composer.
     *
     * @var array
     */
    protected static $views = [
        'partials.pagination',
    ];

    /**
     * Data to be passed to the view before rendering.
     */
    public function with(): array
    {
        return [
            'pagination' => $this->pagination(),
            'arrowLeft' => $this->icon('arrow-left'),
            'arrowRight' => $this->icon('arrow-right'),
        ];
    }

    /**
     * Null with one page.
     *
     * @return array{prev: ?string, next: ?string, pages: list<array{title: string, link: string, current: bool}>}|null
     */
    protected function pagination(): ?array
    {
        global $wp_query;

        $total = (int) $wp_query->max_num_pages;

        if ($total < 2) {
            return null;
        }

        $current = max(1, (int) get_query_var('paged'));
        $pages = [];
        $dots = false;

        for ($n = 1; $n <= $total; $n++) {
            if ($n === $current) {
                $pages[] = ['title' => (string) $n, 'link' => '', 'current' => true];
                $dots = true;
            } elseif ($n <= 1 || $n >= ($current - 2) && $n <= ($current + 2) || $n > ($total - 1)) {
                $pages[] = ['title' => (string) $n, 'link' => get_pagenum_link($n), 'current' => false];
                $dots = true;
            } elseif ($dots) {
                // Timber prints the dots as a link with an empty href.
                $pages[] = ['title' => '&hellip;', 'link' => '', 'current' => false];
                $dots = false;
            }
        }

        return [
            'prev' => $current > 1 ? get_pagenum_link($current - 1) : null,
            'next' => $current < $total ? get_pagenum_link($current + 1) : null,
            'pages' => $pages,
        ];
    }

    /**
     * Føhn: the `icon()` Twig function. The starter's icons, with the WordPress
     * Icons API.
     */
    protected function icon(string $name): string
    {
        return function_exists('wp_get_icon') ? wp_get_icon('sage/' . $name, ['size' => 16]) : '';
    }
}
