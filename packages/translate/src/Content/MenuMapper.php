<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Content;

use Studiometa\Foehn\Contracts\Multilingual;
use Studiometa\Foehn\Contracts\MultilingualWriter;
use WP_Post;
use WP_Term;

/**
 * Maps the items of a source menu to a language: the plan of the translated menu.
 *
 * An item that points to a post or a term points to its translation, and an item whose target has no published
 * translation is left out, with its children. A post or a term that has no language is the same in every
 * language. A custom link keeps its URL, unless it points to the home page, to a page of the site, or to the
 * archive of a translated post type: it then points to the page in the language. A custom link to a page of the
 * site that has no published translation is left out, as an item that points to that page would be. The plan
 * has the item again when the translation is published, so the digest of the plan shows the change.
 */
final readonly class MenuMapper
{
    public function __construct(
        private Multilingual $multilingual,
        private MultilingualWriter $writer,
        private string $source,
    ) {}

    /**
     * The items of the translated menu, in order. The parent of an item is its position in the list, or -1.
     *
     * @return list<MenuItem>
     */
    public function plan(WP_Term $menu, string $code): array
    {
        [$items, $mapped, $kept] = $this->resolve($menu, $code);
        $index = array_flip($kept);
        $plan = [];

        foreach ($kept as $id) {
            $plan[] = $mapped[$id]?->withParent($index[$items[$id]->parent] ?? -1);
        }

        return array_values(array_filter($plan));
    }

    /**
     * The items of the source menu that the plan leaves out: the target of the item, or of one of its parents, has no
     * published translation. A person may want to publish that translation.
     *
     * @return list<MenuItem>
     */
    public function leftOut(WP_Term $menu, string $code): array
    {
        [$items, , $kept] = $this->resolve($menu, $code);

        return array_values(array_filter($items, static fn(MenuItem $item): bool => !in_array($item->id, $kept, true)));
    }

    /**
     * @return array{array<int, MenuItem>, array<int, MenuItem|null>, list<int>} The items of the source menu, the
     *     items as they are in the language, and the ids of the items that are in the plan.
     */
    private function resolve(WP_Term $menu, string $code): array
    {
        $items = [];
        $mapped = [];

        foreach (MenuItem::inMenu($menu->term_id) as $item) {
            $items[$item->id] = $item;
            $mapped[$item->id] = $this->map($item, $code);
        }

        $kept = array_values(array_filter(array_keys($items), static fn(int $id): bool => self::isKept(
            $id,
            $items,
            $mapped,
        )));

        return [$items, $mapped, $kept];
    }

    /**
     * Whether an item is in the plan: it has a target, and so do its parents.
     *
     * @param array<int, MenuItem> $items
     * @param array<int, MenuItem|null> $mapped
     */
    private static function isKept(int $id, array $items, array $mapped): bool
    {
        $seen = [];

        // The list of the items that were seen stops a loop of parents, that WordPress allows in its data.
        while (!array_key_exists($id, $seen)) {
            $seen[$id] = true;

            if (($mapped[$id] ?? null) === null) {
                return false;
            }

            $parent = $items[$id]->parent;

            if ($parent === 0) {
                return true;
            }

            $id = $parent;
        }

        return false;
    }

    /**
     * An item as it is in the language, or null when its target has no published translation.
     */
    private function map(MenuItem $item, string $code): ?MenuItem
    {
        return match ($item->type) {
            'post_type' => $this->withTarget($item, $this->postTarget($item->objectId, $code)),
            'taxonomy' => $this->withTarget($item, $this->termTarget($item->objectId, $item->object, $code)),
            'custom' => $this->withUrl($item, $this->url($item->url, $code)),
            default => $item,
        };
    }

    private function withUrl(MenuItem $item, ?string $url): ?MenuItem
    {
        return $url === null ? null : $item->withUrl($url);
    }

    private function withTarget(MenuItem $item, ?int $target): ?MenuItem
    {
        return $target === null ? null : $item->withObjectId($target);
    }

    /**
     * The published translation of a post, the post itself when it has no language, or null.
     */
    private function postTarget(int $id, string $code): ?int
    {
        $post = get_post($id);

        if (!$post instanceof WP_Post) {
            return null;
        }

        $target = $this->multilingual->language($post) === null
            ? $id
            : $this->multilingual->allTranslations($post)[$code] ?? null;

        return $target !== null && get_post_status($target) === 'publish' ? $target : null;
    }

    /**
     * The translation of a term, the term itself when it has no language, or null.
     */
    private function termTarget(int $id, string $taxonomy, string $code): ?int
    {
        $term = get_term($id, $taxonomy);

        if (!$term instanceof WP_Term) {
            return null;
        }

        return $this->multilingual->language($term) === null
            ? $id
            : $this->multilingual->allTranslations($term)[$code] ?? null;
    }

    /**
     * The URL of a custom link in a language, or null when the link points to a page of the site that has no
     * published translation.
     *
     * The home page gives the home page of the language (its query and its fragment stay), a page of the site gives its translation, and the archive
     * of a translated post type gives the archive in the language. Another URL stays as it is.
     */
    private function url(string $url, string $code): ?string
    {
        $parts = explode('#', $url, 2);
        $base = $parts[0];
        $fragment = count($parts) > 1 ? '#' . $parts[1] : '';
        $key = rtrim($base, '/');

        if ($key === '') {
            return $url;
        }

        // The home page, with or without a query: the query stays on the home page of the language.
        $path = rtrim(explode('?', $base, 2)[0], '/');

        if (in_array($path, [rtrim(home_url(), '/'), rtrim($this->multilingual->url($this->source), '/')], true)) {
            $query = str_contains($base, '?') ? substr($base, (int) strpos($base, '?') + 1) : '';
            $home = $this->multilingual->url($code);

            return $home . ($query === '' ? '' : (str_contains($home, '?') ? '&' : '?') . $query) . $fragment;
        }

        $post = $this->page($base, $key);

        if ($post instanceof WP_Post) {
            $target = $this->postTarget($post->ID, $code);

            return $target !== null ? (string) get_permalink($target) . $fragment : null;
        }

        return $this->archive($key, $base, $code) . $fragment;
    }

    /**
     * The post that a URL opens: a page or a post, or the page of the posts, that WordPress does not find from its URL.
     */
    private function page(string $url, string $key): ?WP_Post
    {
        $post = get_post(url_to_postid($url));

        if ($post instanceof WP_Post) {
            return $post;
        }

        $posts = (int) get_option('page_for_posts');

        return $posts > 0 && $key === rtrim((string) get_permalink($posts), '/') ? get_post($posts) : null;
    }

    /**
     * The URL of the archive of a translated post type in a language, or the URL when it is not such an archive.
     */
    private function archive(string $key, string $url, string $code): string
    {
        // The link of the archive has no query: compare without it, and keep the query in the result.
        $key = rtrim(explode('?', $key, 2)[0], '/');

        foreach (array_keys(get_post_types(['has_archive' => true])) as $type) {
            $archive = get_post_type_archive_link($type);

            if (
                is_string($archive)
                && $key === rtrim($archive, '/')
                && $this->multilingual->isTranslatedPostType($type)
            ) {
                return $this->writer->urlIn($url, $code);
            }
        }

        return $url;
    }
}
