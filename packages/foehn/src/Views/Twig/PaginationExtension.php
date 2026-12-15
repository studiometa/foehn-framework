<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Views\Twig;

use Studiometa\Foehn\Attributes\AsTwigExtension;
use Studiometa\Foehn\Query\Pagination;
use Studiometa\Foehn\Query\Paginator;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `foehn_pagination()`: the {@see Pagination} of the main query or of a custom query.
 *
 * ```twig
 * {% set pagination = foehn_pagination() %}               {# main query #}
 * {% set pagination = foehn_pagination(projects) %}       {# a PostQuery #}
 * {% set pagination = foehn_pagination(posts, mid_size: 1, end_size: 1) %}
 * {% set pagination = foehn_pagination(news, page_parameter: 'news-page') %}
 * ```
 */
#[AsTwigExtension]
final class PaginationExtension extends AbstractExtension
{
    public function __construct(
        private readonly Paginator $paginator,
    ) {}

    public function getName(): string
    {
        return 'foehn_pagination';
    }

    /** @return list<TwigFunction> */
    public function getFunctions(): array
    {
        return [
            new TwigFunction('foehn_pagination', $this->pagination(...)),
        ];
    }

    public function pagination(
        mixed $query = null,
        int $midSize = 2,
        int $endSize = 1,
        ?string $pageParameter = null,
        ?string $baseUrl = null,
    ): Pagination {
        return $this->paginator->paginate($query, $midSize, $endSize, $pageParameter, $baseUrl);
    }
}
