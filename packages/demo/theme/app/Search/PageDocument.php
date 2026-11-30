<?php

declare(strict_types=1);

namespace Demo\Search;

use Studiometa\Foehn\Search\Attributes\AsSearchDocument;
use Studiometa\Foehn\Search\Contracts\SearchDocumentInterface;
use Studiometa\Foehn\Search\Document;
use WP_Post;

use function Studiometa\Foehn\multilingual;

/**
 * A page in the search index, with the default fields.
 *
 * The Home and Journal pages are listings with no text of their own, so `null` keeps
 * them and their translations out of the index.
 */
#[AsSearchDocument(postType: 'page')]
final class PageDocument implements SearchDocumentInterface
{
    public function toDocument(WP_Post $post): ?array
    {
        return in_array($post->ID, self::listings(), true) ? null : Document::fromPost($post);
    }

    /**
     * The front page and the posts page, in every language.
     *
     * @return list<int>
     */
    private static function listings(): array
    {
        $ids = [];

        foreach (['page_on_front', 'page_for_posts'] as $option) {
            $id = (int) get_option($option);
            $page = $id > 0 ? get_post($id) : null;
            $translations = $page instanceof WP_Post ? multilingual()?->translations($page) ?? [] : [];

            $ids = [...$ids, $id, ...array_values($translations)];
        }

        return $ids;
    }
}
