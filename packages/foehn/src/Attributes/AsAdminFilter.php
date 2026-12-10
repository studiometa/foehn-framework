<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Attributes;

use Attribute;

/**
 * Add a dropdown that filters the admin list of a post type.
 *
 * The attribute goes on the model, repeatably, as #[AsPostMeta] does. The
 * dropdown shows beside the "Filter" button of the list, and the selected value
 * filters the list by a meta key or through a method.
 *
 * Usage:
 * ```php
 * #[AsPostType(name: 'product', singular: 'Product', plural: 'Products')]
 * #[AsAdminFilter(key: 'color', label: 'All colors', options: ['red' => 'Red', 'blue' => 'Blue'], meta: 'color')]
 * #[AsAdminFilter(key: 'stock', label: 'All stock', options: ['out' => 'Out of stock'], query: 'filterStock')]
 * final class Product extends Post
 * {
 *     public static function filterStock(WP_Query $query, string $value): void
 *     {
 *         $metaQuery = (array) $query->get('meta_query', []);
 *         $metaQuery[] = ['key' => 'stock', 'value' => 0, 'type' => 'NUMERIC'];
 *
 *         $query->set('meta_query', $metaQuery);
 *     }
 * }
 * ```
 *
 * The attribute holds what the filter is, not the hooks that draw it, as
 * #[AsAdminColumn] does.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class AsAdminFilter
{
    /**
     * @param string $key The name of the dropdown, and of the URL parameter that
     *   holds the selected value. Do not use a WordPress query var (`year`, `name`, `s`)
     * @param string $label The first option, which shows every post: "All colors"
     * @param array<string|int, string> $options The values of the dropdown, as value => label
     * @param string|null $meta The meta key whose value must be the selected value
     * @param string|null $query The name of a public static method on the
     *   declaring class, `(WP_Query $query, string $value): void`, that filters the
     *   list. Not a closure: an item reaches the discovery cache through var_export()
     * @param string|null $postType The post type of the list. Inferred from
     *   #[AsPostType] or #[AsTimberModel] on the same class
     */
    public function __construct(
        public string $key,
        public string $label,
        public array $options,
        public ?string $meta = null,
        public ?string $query = null,
        public ?string $postType = null,
    ) {}
}
