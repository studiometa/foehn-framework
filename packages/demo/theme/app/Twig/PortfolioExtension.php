<?php

declare(strict_types=1);

namespace Demo\Twig;

use Studiometa\Foehn\Attributes\AsTwigExtension;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * The theme's own Twig filters.
 *
 * #[AsTwigExtension] is the whole registration: discovery finds the class, the
 * container builds it, and Føhn adds it to Timber's Twig environment.
 */
#[AsTwigExtension]
final class PortfolioExtension extends AbstractExtension
{
    /**
     * @return list<TwigFilter>
     */
    public function getFilters(): array
    {
        return [new TwigFilter('plural', $this->plural(...))];
    }

    /**
     * A count with its noun, in the language of the page: `{{ 5|plural('%d image', '%d images') }}`
     * is "5 images".
     *
     * The two forms are the strings of the theme's text domain, so `_n()` picks the
     * translation and the plural rule of the locale: French says "0 image", English
     * "0 images".
     */
    public function plural(int|float|string $count, string $singular, string $plural): string
    {
        $count = (int) $count;

        return sprintf(_n($singular, $plural, $count, 'demo-theme'), $count);
    }
}
