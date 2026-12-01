<?php

declare(strict_types=1);

namespace Demo\Search;

use Studiometa\Foehn\Search\Attributes\AsSearchDocument;
use Studiometa\Foehn\Search\Contracts\SearchDocumentInterface;
use Studiometa\Foehn\Search\Document;
use WP_Post;

/**
 * A venue in the search index: the default fields, and its address, city, country and
 * opening hours. A search for "Lyon" or "Allemagne" finds the venues there, and the
 * venue locator reads the same index for its text search.
 *
 * `search.config.php` names the four fields in `searchableAttributes`.
 */
#[AsSearchDocument(postType: 'place')]
final class PlaceDocument implements SearchDocumentInterface
{
    public function toDocument(WP_Post $post): ?array
    {
        return [
            ...Document::fromPost($post),
            'address' => trim(self::meta($post, 'street') . ' ' . self::meta($post, 'postal_code')),
            'city' => self::meta($post, 'city'),
            'country' => self::meta($post, 'country'),
            'opening_hours' => self::meta($post, 'opening_hours'),
        ];
    }

    private static function meta(WP_Post $post, string $key): string
    {
        $value = get_post_meta($post->ID, $key, true);

        return is_scalar($value) ? trim((string) $value) : '';
    }
}
