<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Attributes;

use Attribute;

/**
 * Add a column to the admin list of a post type.
 *
 * The attribute goes on the model, repeatably, as #[AsPostMeta] does: the model
 * already declares its post type and holds the keys the column shows.
 *
 * Usage:
 * ```php
 * #[AsPostType(name: 'product', singular: 'Product', plural: 'Products')]
 * #[AsAdminColumn(key: 'price', label: 'Price', meta: 'price', sortable: true, numeric: true)]
 * #[AsAdminColumn(key: 'stock', label: 'Stock', render: 'stockColumn', after: 'title')]
 * final class Product extends Post
 * {
 *     public static function stockColumn(int $postId): string
 *     {
 *         return esc_html((string) get_post_meta($postId, 'stock', true));
 *     }
 * }
 * ```
 *
 * The attribute holds what the column is, not the hooks that draw it: the
 * discovery adds it to the classic list table today, and the same data can
 * describe an Entity Fields API field if WordPress moves the post lists there.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class AsAdminColumn
{
    /**
     * @param string $key The column id. It is also the `orderby` value of a sortable column
     * @param string $label The column header
     * @param string|null $meta The meta key the column shows, and sorts by
     * @param string|null $render The name of a public static method on the
     *   declaring class, `(int $postId): string`, that returns the HTML of a cell.
     *   Not a closure: an item reaches the discovery cache through var_export()
     * @param bool $sortable Whether the column header sorts the list, by `meta`
     *   or through `sort`
     * @param bool $numeric Whether `meta` holds a number, so that 9 sorts before 10
     * @param string|null $sort The name of a public static method on the
     *   declaring class, `(WP_Query $query, string $order): void`, that sorts the
     *   list. A column with `sort` is sortable
     * @param string|null $after The column after which this one goes. Before the
     *   date column when null, or when the list has no such column
     * @param string|null $postType The post type of the list. Inferred from
     *   #[AsPostType] or #[AsTimberModel] on the same class
     */
    public function __construct(
        public string $key,
        public string $label,
        public ?string $meta = null,
        public ?string $render = null,
        public bool $sortable = false,
        public bool $numeric = false,
        public ?string $sort = null,
        public ?string $after = null,
        public ?string $postType = null,
    ) {}

    /**
     * Whether the column header sorts the list.
     */
    public function isSortable(): bool
    {
        return $this->sortable || $this->sort !== null;
    }
}
