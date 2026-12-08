<?php

declare(strict_types=1);

namespace Demo\Hooks;

use stdClass;
use Studiometa\Foehn\Attributes\AsFilter;

/**
 * The names of the post types and taxonomies a visitor reads, in the language of the page.
 *
 * The attributes and `places.config.php` give English labels: an attribute argument
 * cannot call __(). The search page prints the name of each post type, the venue
 * locator the name of each facet taxonomy, and an archive its post type in the title
 * of the page. The other labels are for the admin and stay in English.
 */
final class LabelHooks
{
    #[AsFilter('post_type_labels_post')]
    public function post(stdClass $labels): stdClass
    {
        return self::names($labels, __('Posts', 'demo-theme'), __('Post', 'demo-theme'));
    }

    #[AsFilter('post_type_labels_page')]
    public function page(stdClass $labels): stdClass
    {
        return self::names($labels, __('Pages', 'demo-theme'), __('Page', 'demo-theme'));
    }

    #[AsFilter('post_type_labels_project')]
    public function project(stdClass $labels): stdClass
    {
        return self::names($labels, __('Projects', 'demo-theme'), __('Project', 'demo-theme'));
    }

    #[AsFilter('post_type_labels_place')]
    public function place(stdClass $labels): stdClass
    {
        return self::names($labels, __('Venues', 'demo-theme'), __('Venue', 'demo-theme'));
    }

    #[AsFilter('taxonomy_labels_project_category')]
    public function projectCategory(stdClass $labels): stdClass
    {
        return self::names($labels, __('Series', 'demo-theme'), __('Series', 'demo-theme'));
    }

    #[AsFilter('taxonomy_labels_place_type')]
    public function placeType(stdClass $labels): stdClass
    {
        return self::names($labels, __('Venue types', 'demo-theme'), __('Venue type', 'demo-theme'));
    }

    #[AsFilter('taxonomy_labels_venue_region')]
    public function venueRegion(stdClass $labels): stdClass
    {
        return self::names($labels, __('Regions', 'demo-theme'), __('Region', 'demo-theme'));
    }

    private static function names(stdClass $labels, string $name, string $singularName): stdClass
    {
        $labels->name = $name;
        $labels->singular_name = $singularName;

        return $labels;
    }
}
