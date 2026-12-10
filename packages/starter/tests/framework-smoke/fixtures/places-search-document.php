<?php

declare(strict_types=1);

/**
 * The search document of the smoke places, registered through `SearchDocumentDiscovery`
 * as a theme class is.
 *
 * `places-search.php` requires it for its `index` mode. `PlacesSearchTest` also installs
 * it as a mu-plugin for the requests that read the suggestions over HTTP: the class
 * and the document then exist before `wp eval-file` requires this file, so each is
 * declared and registered once.
 */

use Studiometa\Foehn\Search\Attributes\AsSearchDocument;
use Studiometa\Foehn\Search\Contracts\SearchDocumentInterface;
use Studiometa\Foehn\Search\Discovery\SearchDocumentDiscovery;
use Studiometa\Foehn\Search\Document;
use Studiometa\Foehn\Search\SearchDocuments;
use Tempest\Discovery\DiscoveryLocation;
use Tempest\Reflection\ClassReflector;

use function Tempest\Container\get;

if (!class_exists(SearchDocumentDiscovery::class)) {
    return;
}

// Declared in a condition, so PHP declares it when this line runs, never twice.
if (!class_exists('SmokePlaceDocument', false)) {
    #[AsSearchDocument(postType: 'place')]
    final class SmokePlaceDocument implements SearchDocumentInterface
    {
        public function toDocument(WP_Post $post): ?array
        {
            return (
                str_starts_with($post->post_name, 'smoke-places-')
                    ? [...Document::fromPost($post), 'city' => (string) get_post_meta($post->ID, 'city', true)]
                    : null
            );
        }
    }
}

$smokeRegisterPlaceDocument = static function (): void {
    if (get(SearchDocuments::class)->has('place')) {
        return;
    }

    $discovery = get(SearchDocumentDiscovery::class);
    $discovery->discover(new DiscoveryLocation('Smoke\\', __DIR__), new ClassReflector(SmokePlaceDocument::class));
    $discovery->apply();
};

// A mu-plugin is loaded before the discoveries apply on `init`; `wp eval-file` runs after.
did_action('init') ? $smokeRegisterPlaceDocument() : add_action('init', $smokeRegisterPlaceDocument, 20);
