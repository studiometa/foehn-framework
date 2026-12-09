<?php

declare(strict_types=1);

use Studiometa\Foehn\Admin\PostListTable;
use Studiometa\Foehn\Attributes\AsAdminColumn;
use Studiometa\Foehn\Discovery\AdminListDiscovery;
use Studiometa\Foehn\Discovery\DiscoveryProblems;
use Tests\Fixtures\AdminList\Product;

function productListTable(): PostListTable
{
    $discovery = new AdminListDiscovery(new DiscoveryProblems());

    discoverFixture($discovery, Product::class);

    return $discovery->tables()[0];
}

function productListQuery(array $vars = []): WP_Query
{
    $query = new WP_Query();
    $query->query_vars = ['post_type' => 'product', ...$vars];

    return $query;
}

beforeEach(fn() => wp_stub_reset());

describe('PostListTable columns', function () {
    it('puts a column before the date column', function () {
        $table = new PostListTable('product', Product::class, [new AsAdminColumn('price', 'Price', meta: 'price')]);

        expect($table->addColumns(['cb' => '', 'title' => 'Title', 'author' => 'Author', 'date' => 'Date']))->toBe([
            'cb' => '',
            'title' => 'Title',
            'author' => 'Author',
            'price' => 'Price',
            'date' => 'Date',
        ]);
    });

    it('puts a column after the column it names', function () {
        $table = new PostListTable('product', Product::class, [
            new AsAdminColumn('price', 'Price', meta: 'price', after: 'title'),
        ]);

        expect(array_keys($table->addColumns(['cb' => '', 'title' => 'Title', 'author' => 'Author'])))->toBe([
            'cb',
            'title',
            'price',
            'author',
        ]);
    });

    it('puts a column at the end when the list has no date column', function () {
        $table = new PostListTable('product', Product::class, [
            new AsAdminColumn('price', 'Price', meta: 'price', after: 'missing'),
        ]);

        expect(array_keys($table->addColumns(['cb' => '', 'title' => 'Title'])))->toBe(['cb', 'title', 'price']);
    });

    it('escapes the header', function () {
        expect(productListTable()->addColumns([])['stock'])->toBe('Stock &lt;b&gt;');
    });

    it('prints the escaped meta value', function () {
        $GLOBALS['wp_stub_post_meta'][7] = ['price' => '12 <em>€</em>'];

        ob_start();
        productListTable()->printCell('price', 7);

        expect(ob_get_clean())->toBe('12 &lt;em&gt;€&lt;/em&gt;');
    });

    it('prints a list of values with commas', function () {
        $table = new PostListTable('product', Product::class, [new AsAdminColumn('tags', 'Tags', meta: 'tags')]);
        $GLOBALS['wp_stub_post_meta'][7] = ['tags' => ['a', '', 'b']];

        expect($table->cell($table->columns[0], 7))->toBe('a, b');
    });

    it('prints a dash for an empty value', function () {
        ob_start();
        productListTable()->printCell('sku', 7);

        expect(ob_get_clean())->toBe('<span aria-hidden="true">&#8212;</span>');
    });

    it('prints what the render method returns', function () {
        ob_start();
        productListTable()->printCell('stock', 7);

        expect(ob_get_clean())->toBe('<strong>7</strong>');
    });

    it('prints nothing for a column it does not declare', function () {
        ob_start();
        productListTable()->printCell('seo_score', 7);

        expect(ob_get_clean())->toBe('');
    });

    it('makes the sortable columns sortable, by their key', function () {
        expect(productListTable()->addSortableColumns(['title' => 'title']))->toBe([
            'title' => 'title',
            'price' => 'price',
            'rating' => 'rating',
        ]);
    });
});

describe('PostListTable filters', function () {
    it('prints a dropdown for each filter above the list', function () {
        ob_start();
        productListTable()->printFilters('product', 'top', ['color' => 'blue']);
        $html = (string) ob_get_clean();

        expect($html)->toContain('<label class="screen-reader-text" for="filter-by-color">All colors</label>');
        expect($html)->toContain('<select name="color" id="filter-by-color"><option value="">All colors</option>');
        expect($html)->toContain('<option value="blue" selected="selected">Blue &lt;i&gt;</option>');
        expect($html)->toContain('<option value="red">Red</option>');
        expect($html)->toContain('<select name="in_stock" id="filter-by-in_stock">');
    });

    it('prints nothing for another post type or below the list', function () {
        ob_start();
        productListTable()->printFilters('post', 'top', []);
        productListTable()->printFilters('product', 'bottom', []);

        expect(ob_get_clean())->toBe('');
    });

    it('filters by the meta key', function () {
        $query = productListQuery();

        productListTable()->query($query, ['color' => 'red']);

        expect($query->get('meta_query'))->toBe([['key' => 'color', 'value' => 'red']]);
    });

    it('keeps the meta query that is already there', function () {
        $query = productListQuery(['meta_query' => [['key' => 'size', 'value' => 'l']]]);

        productListTable()->query($query, ['color' => 'red']);

        expect($query->get('meta_query'))->toBe([
            ['key' => 'size', 'value' => 'l'],
            ['key' => 'color', 'value' => 'red'],
        ]);
    });

    it('ignores a value that is not one of the options', function () {
        // The URL cannot put a value of its own in the query.
        $query = productListQuery();

        productListTable()->query($query, ['color' => 'green', 'in_stock' => '2']);

        expect($query->get('meta_query'))->toBe('');
        expect($query->get('foehn_test_stock'))->toBe('');
    });

    it('gives the selected value to the query method', function () {
        $query = productListQuery();

        productListTable()->query($query, ['in_stock' => '0']);

        expect($query->get('foehn_test_stock'))->toBe('0');
    });

    it('leaves another post type alone', function () {
        $query = productListQuery(['post_type' => 'post']);

        productListTable()->query($query, ['color' => 'red']);

        expect($query->get('meta_query'))->toBe('');
    });

    it('leaves a secondary query alone', function () {
        $query = productListQuery();
        $query->set_main_query(false);

        productListTable()->query($query, ['color' => 'red']);

        expect($query->get('meta_query'))->toBe('');
    });
});

describe('PostListTable sorting', function () {
    it('sorts by the meta key, and keeps the posts with no value', function () {
        $query = productListQuery(['orderby' => 'price', 'order' => 'asc']);

        productListTable()->query($query, []);

        expect($query->get('meta_query'))->toBe([
            [
                'relation' => 'OR',
                PostListTable::SORT_CLAUSE => ['key' => 'price', 'compare' => 'NOT EXISTS', 'type' => 'NUMERIC'],
                ['key' => 'price', 'compare' => 'EXISTS'],
            ],
        ]);
        expect($query->get('orderby'))->toBe([PostListTable::SORT_CLAUSE => 'ASC']);
    });

    it('sorts descending unless the order is ascending', function () {
        $query = productListQuery(['orderby' => 'price', 'order' => 'nonsense']);

        productListTable()->query($query, []);

        expect($query->get('orderby'))->toBe([PostListTable::SORT_CLAUSE => 'DESC']);
    });

    it('sorts as text unless the column is numeric', function () {
        $table = new PostListTable('product', Product::class, [
            new AsAdminColumn('sku', 'SKU', meta: 'sku', sortable: true),
        ]);
        $query = productListQuery(['orderby' => 'sku']);

        $table->query($query, []);

        expect($query->get('meta_query')[0][PostListTable::SORT_CLAUSE]['type'])->toBe('CHAR');
    });

    it('gives the order to the sort method', function () {
        $query = productListQuery(['orderby' => 'rating', 'order' => 'ASC']);

        productListTable()->query($query, []);

        expect($query->get('foehn_test_sorted'))->toBe('ASC');
        expect($query->get('orderby'))->toBe('rating');
    });

    it('does not sort by a column that is not sortable', function () {
        $query = productListQuery(['orderby' => 'sku']);

        productListTable()->query($query, []);

        expect($query->get('meta_query'))->toBe('');
        expect($query->get('orderby'))->toBe('sku');
    });

    it('filters and sorts together', function () {
        $query = productListQuery(['orderby' => 'price']);

        productListTable()->query($query, ['color' => 'red']);

        expect($query->get('meta_query'))->toHaveCount(2);
        expect($query->get('meta_query')[0])->toBe(['key' => 'color', 'value' => 'red']);
    });
});
