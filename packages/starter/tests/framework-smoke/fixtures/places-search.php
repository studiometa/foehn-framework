<?php

declare(strict_types=1);

/**
 * studiometa/foehn-places with studiometa/foehn-search, set up and read for
 * `PlacesSearchTest`, through `wp eval-file`.
 *
 * - `installed`: 1 when both packages are installed, else 0.
 * - `setup`: two places with coordinates and a city.
 * - `search <q> <index|substring>`: the eligible places of a text search, as JSON: their
 *   titles in order, and whether the index ranked them. With `index`, the run registers
 *   a search document for `place` through `SearchDocumentDiscovery`, as a theme class
 *   is (`places-search-document.php`), and rebuilds the index first. With `substring`,
 *   `place` has no search document.
 * - `suggestions-url <index|none>`: the place suggestions URL the locator template
 *   reads, or `null`. With `index`, `place` has its search document.
 * - `teardown`: removes the places and the indexes.
 *
 * Prints one line, because `Site::wp()` hands back the last line.
 */

use Studiometa\Foehn\Places\Search\PlaceSearch;
use Studiometa\Foehn\Places\Search\PlaceSearchRequest;
use Studiometa\Foehn\Places\View\PlacesView;
use Studiometa\Foehn\Search\Config\SearchConfig;
use Studiometa\Foehn\Search\Discovery\SearchDocumentDiscovery;
use Studiometa\Foehn\Search\Indexer;

use function Tempest\Container\get;

/** @var list<string> $args */
if (($args[0] ?? '') === 'installed') {
    echo class_exists(PlaceSearch::class) && class_exists(SearchDocumentDiscovery::class) ? 1 : 0;

    return;
}

$places = [
    'smoke-places-gallery' => ['Smoke gallery of light', 45.764, 4.8357, 'Lyon'],
    'smoke-places-bookshop' => ['Smoke bookshop', 48.853, 2.347, 'Paris'],
];

switch ($args[0] ?? '') {
    case 'setup':
        foreach ($places as $slug => [$title, $latitude, $longitude, $city]) {
            if (get_page_by_path($slug, OBJECT, 'place') !== null) {
                continue;
            }

            wp_insert_post([
                'post_title' => $title,
                'post_name' => $slug,
                'post_status' => 'publish',
                'post_type' => 'place',
                'meta_input' => ['latitude' => $latitude, 'longitude' => $longitude, 'city' => $city],
            ]);
        }

        echo 'done';
        break;

    case 'search':
        if (($args[2] ?? '') === 'index') {
            require __DIR__ . '/places-search-document.php';
            get(Indexer::class)->rebuild();
        }

        $search = get(PlaceSearch::class);
        $search->parse('q=' . rawurlencode($args[1] ?? ''));
        $query = new WP_Query();
        $search->narrow($query);
        $ids = array_filter($query->get('post__in'));

        echo json_encode([
            'titles' => array_values(array_map(static fn(int $id): string => get_the_title($id), $ids)),
            'orderby' => $query->get('orderby'),
        ]);
        break;

    case 'suggestions-url':
        if (($args[1] ?? '') === 'index') {
            require __DIR__ . '/places-search-document.php';
        }

        echo get(PlacesView::class)->suggestionsUrl() ?? 'null';
        break;

    case 'teardown':
        foreach (array_keys($places) as $slug) {
            $post = get_page_by_path($slug, OBJECT, 'place');

            if ($post !== null) {
                wp_delete_post($post->ID, true);
            }
        }

        exec('rm -rf ' . escapeshellarg(get(SearchConfig::class)->directory()));

        echo 'done';
        break;
}
