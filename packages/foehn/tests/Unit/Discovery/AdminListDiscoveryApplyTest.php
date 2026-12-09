<?php

declare(strict_types=1);

use Studiometa\Foehn\Discovery\AdminListDiscovery;
use Studiometa\Foehn\Discovery\DiscoveryProblems;
use Tests\Fixtures\AdminList\Article;
use Tests\Fixtures\AdminList\Product;

/**
 * The hooks that apply() added, as "add_filter hook" and "add_action hook".
 *
 * @return list<string>
 */
function adminListHooks(): array
{
    $hooks = [];

    foreach (['add_filter', 'add_action'] as $function) {
        foreach (wp_stub_get_calls($function) as $call) {
            $hooks[] = $function . ' ' . $call['args']['hook'];
        }
    }

    return $hooks;
}

function applyAdminList(string ...$fixtures): AdminListDiscovery
{
    $discovery = new AdminListDiscovery(new DiscoveryProblems());

    foreach ($fixtures as $fixture) {
        discoverFixture($discovery, $fixture);
    }

    $discovery->apply();

    return $discovery;
}

beforeEach(function () {
    wp_stub_reset();
    $GLOBALS['wp_stub_is_admin'] = true;
});

describe('AdminListDiscovery::apply', function () {
    it('adds the list table hooks of the post type', function () {
        applyAdminList(Product::class);

        expect(adminListHooks())->toBe([
            'add_filter manage_product_posts_columns',
            'add_filter manage_edit-product_sortable_columns',
            'add_action manage_product_posts_custom_column',
            'add_action restrict_manage_posts',
            'add_action pre_get_posts',
        ]);
    });

    it('gives the cell hook its two arguments', function () {
        applyAdminList(Product::class);

        $cell = array_values(array_filter(
            wp_stub_get_calls('add_action'),
            static fn(array $call): bool => $call['args']['hook'] === 'manage_product_posts_custom_column',
        ));

        expect($cell[0]['args']['acceptedArgs'])->toBe(2);
    });

    it('leaves the query alone when no column sorts and no filter filters', function () {
        applyAdminList(Article::class);

        expect(adminListHooks())->toBe([
            'add_filter manage_post_posts_columns',
            'add_filter manage_edit-post_sortable_columns',
            'add_action manage_post_posts_custom_column',
        ]);
    });

    it('adds nothing outside the admin', function () {
        $GLOBALS['wp_stub_is_admin'] = false;

        applyAdminList(Product::class);

        expect(adminListHooks())->toBe([]);
    });

    it('adds nothing when nothing was discovered', function () {
        applyAdminList();

        expect(adminListHooks())->toBe([]);
    });

    it('adds the columns through the registered filter', function () {
        applyAdminList(Product::class);

        $headers = apply_filters('manage_product_posts_columns', ['cb' => '', 'title' => 'Title', 'date' => 'Date']);

        expect(array_keys($headers))->toBe(['cb', 'title', 'stock', 'price', 'rating', 'sku', 'date']);
    });

    it('builds one table for each class', function () {
        $discovery = new AdminListDiscovery(new DiscoveryProblems());

        discoverFixture($discovery, Product::class);
        discoverFixture($discovery, Article::class);

        $tables = $discovery->tables();

        expect($tables)->toHaveCount(2);
        expect($tables[0]->postType)->toBe('product');
        expect($tables[0]->className)->toBe(Product::class);
        expect($tables[0]->columns)->toHaveCount(4);
        expect($tables[0]->filters)->toHaveCount(2);
        expect($tables[1]->postType)->toBe('post');
        expect($tables[1]->filters)->toBe([]);
    });
});
