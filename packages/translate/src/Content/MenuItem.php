<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Content;

/**
 * An item of a navigation menu, with the fields that Føhn copies, translates and compares.
 *
 * In a menu of WordPress, `$parent` is the id of the parent item, or 0. In the plan of a translated menu, it is the
 * position of the parent item in the plan, or -1.
 */
final readonly class MenuItem
{
    /**
     * The URL of the language switcher of Polylang, an item whose title and options are the plugin's.
     */
    public const string SWITCHER = '#pll_switcher';

    private const string SWITCHER_META = '_pll_menu_item';

    public function __construct(
        public int $id,
        public int $parent,
        public string $type,
        public string $object,
        public int $objectId,
        public string $title,
        public string $attrTitle,
        public string $description,
        public string $url,
        public string $target,
        public string $classes,
        public string $xfn,
        public mixed $meta,
    ) {}

    /**
     * The items of a menu, in order.
     *
     * @return list<self>
     */
    public static function inMenu(int $menu): array
    {
        $items = wp_get_nav_menu_items($menu);

        return is_array($items) ? array_values(array_map(self::fromWordPress(...), $items)) : [];
    }

    /**
     * An item as `wp_get_nav_menu_items()` gives it. The title, the title attribute and the description are the
     * ones that WordPress stored: an item with no title of its own has none, and shows the title of its target.
     *
     * @param object{db_id: int|string, menu_item_parent: int|string, type: string, object: string, object_id: int|string, post_title?: string, attr_title?: string, post_content?: string, url?: string, target?: string, classes?: mixed, xfn?: string} $item
     */
    public static function fromWordPress(object $item): self
    {
        $classes = is_array($item->classes ?? null) ? array_filter(array_map(strval(...), $item->classes)) : [];
        $url = $item->url ?? '';

        return new self(
            id: (int) $item->db_id,
            parent: (int) $item->menu_item_parent,
            type: $item->type,
            object: $item->object,
            objectId: $item->type === 'custom' ? 0 : (int) $item->object_id,
            title: $item->post_title ?? '',
            attrTitle: $item->attr_title ?? '',
            description: $item->post_content ?? '',
            // The URL of an item that points to a post or a term is the one of its target.
            url: $item->type === 'custom' ? $url : '',
            target: $item->target ?? '',
            classes: implode(' ', $classes),
            xfn: $item->xfn ?? '',
            // The options of the language switcher, that Polylang keeps in the meta of the item.
            meta: $url === self::SWITCHER ? get_post_meta((int) $item->db_id, self::SWITCHER_META, true) : null,
        );
    }

    /**
     * Save the meta of the item, the options of the language switcher.
     */
    public function saveMeta(int $id): void
    {
        if ($this->meta !== null && $this->meta !== '') {
            update_post_meta($id, self::SWITCHER_META, wp_slash($this->meta));
        }
    }

    public function isSwitcher(): bool
    {
        return $this->url === self::SWITCHER;
    }

    public function withParent(int $parent): self
    {
        return new self(
            $this->id,
            $parent,
            $this->type,
            $this->object,
            $this->objectId,
            $this->title,
            $this->attrTitle,
            $this->description,
            $this->url,
            $this->target,
            $this->classes,
            $this->xfn,
            $this->meta,
        );
    }

    public function withObjectId(int $objectId): self
    {
        return new self(
            $this->id,
            $this->parent,
            $this->type,
            $this->object,
            $objectId,
            $this->title,
            $this->attrTitle,
            $this->description,
            $this->url,
            $this->target,
            $this->classes,
            $this->xfn,
            $this->meta,
        );
    }

    public function withUrl(string $url): self
    {
        return new self(
            $this->id,
            $this->parent,
            $this->type,
            $this->object,
            $this->objectId,
            $this->title,
            $this->attrTitle,
            $this->description,
            $url,
            $this->target,
            $this->classes,
            $this->xfn,
            $this->meta,
        );
    }

    public function withTexts(string $title, string $attrTitle, string $description): self
    {
        return new self(
            $this->id,
            $this->parent,
            $this->type,
            $this->object,
            $this->objectId,
            $title,
            $attrTitle,
            $description,
            $this->url,
            $this->target,
            $this->classes,
            $this->xfn,
            $this->meta,
        );
    }

    /**
     * The fields to compare, without the id: two items with the same fields are the same item.
     *
     * @return array<string, mixed>
     */
    public function fields(): array
    {
        return [
            'parent' => $this->parent,
            'type' => $this->type,
            'object' => $this->object,
            'object_id' => $this->objectId,
            'title' => $this->title,
            'attr_title' => $this->attrTitle,
            'description' => $this->description,
            'url' => $this->url,
            'target' => $this->target,
            'classes' => $this->classes,
            'xfn' => $this->xfn,
            'meta' => $this->meta,
        ];
    }
}
