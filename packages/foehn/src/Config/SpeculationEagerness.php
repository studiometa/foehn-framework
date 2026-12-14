<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Config;

/**
 * How early the browser prefetches a link, in the speculation rules of WordPress.
 *
 * The values of WordPress, without `immediate`, which WordPress refuses for the
 * rules of a whole document.
 */
enum SpeculationEagerness: string
{
    /** When the visitor presses on the link. The WordPress default. */
    case Conservative = 'conservative';

    /** When the pointer stays on the link for a short time. */
    case Moderate = 'moderate';

    /** When the pointer moves over the link. */
    case Eager = 'eager';
}
