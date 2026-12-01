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
 *   is, and rebuilds the index first. With `substring`, `place` has no search document.
 * - `teardown`: removes the places and the indexes.
 *
 * Prints one line, because `Site::wp()` hands back the last line.
 */

use Studiometa\Foehn\Places\Search\PlaceSearch;
use Studiometa\Foehn\Places\Search\PlaceSearchRequest;
use Studiometa\Foehn\Search\Attributes\AsSearchDocument;
use Studiometa\Foehn\Search\Config\SearchConfig;
use Studiometa\Foehn\Search\Contracts\SearchDocumentInterface;
use Studiometa\Foehn\Search\Discovery\SearchDocumentDiscovery;
use Studiometa\Foehn\Search\Document;
use Studiometa\Foehn\Search\Indexer;
use Tempest\Discovery\DiscoveryLocation;
use Tempest\Reflection\ClassReflector;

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
            #[AsSearchDocument(postType: 'place')]
            final class SmokePlaceDocument implements SearchDocumentInterface
            {
                public function toDocument(WP_Post $post): ?array
                {
                    return str_starts_with($post->post_name, 'smoke-places-')
                        ? [...Document::fromPost($post), 'city' => (string) get_post_meta($post->ID, 'city', true)]
                        : null;
                }
            }

            $discovery = get(SearchDocumentDiscovery::class);
            $discovery->discover(new DiscoveryLocation('Smoke\\', __DIR__), new ClassReflector(SmokePlaceDocument::class));
            $discovery->apply();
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
