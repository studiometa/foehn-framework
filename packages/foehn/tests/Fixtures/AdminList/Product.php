<?php

declare(strict_types=1);

namespace Tests\Fixtures\AdminList;

use Studiometa\Foehn\Attributes\AsAdminColumn;
use Studiometa\Foehn\Attributes\AsAdminFilter;
use Studiometa\Foehn\Attributes\AsPostType;
use Timber\Post;
use WP_Query;

#[AsPostType(name: 'product', singular: 'Product', plural: 'Products')]
#[AsAdminColumn(key: 'price', label: 'Price', meta: 'price', sortable: true, numeric: true)]
#[AsAdminColumn(key: 'stock', label: 'Stock <b>', render: 'stockColumn', after: 'title')]
#[AsAdminColumn(key: 'rating', label: 'Rating', meta: 'rating', sort: 'sortByRating')]
#[AsAdminColumn(key: 'sku', label: 'SKU', meta: 'sku')]
#[AsAdminFilter(key: 'color', label: 'All colors', options: ['red' => 'Red', 'blue' => 'Blue <i>'], meta: 'color')]
#[AsAdminFilter(
    key: 'in_stock',
    label: 'All stock',
    options: [1 => 'In stock', 0 => 'Out of stock'],
    query: 'filterStock',
)]
final class Product extends Post
{
    public static function stockColumn(int $postId): string
    {
        return '<strong>' . $postId . '</strong>';
    }

    public static function sortByRating(WP_Query $query, string $order): void
    {
        $query->set('foehn_test_sorted', $order);
    }

    public static function filterStock(WP_Query $query, string $value): void
    {
        $query->set('foehn_test_stock', $value);
    }
}
