<?php

declare(strict_types=1);

use Studiometa\Foehn\Attributes\AsAdminColumn;
use Studiometa\Foehn\Attributes\AsAdminFilter;
use Studiometa\Foehn\Discovery\AdminListDiscovery;
use Studiometa\Foehn\Discovery\DiscoveryProblems;
use Tests\Fixtures\AdminList\AbstractBase;
use Tests\Fixtures\AdminList\Article;
use Tests\Fixtures\AdminList\EmptyColumn;
use Tests\Fixtures\AdminList\FilterWithoutOptions;
use Tests\Fixtures\AdminList\FilterWithoutTarget;
use Tests\Fixtures\AdminList\InstanceRender;
use Tests\Fixtures\AdminList\MissingQuery;
use Tests\Fixtures\AdminList\MissingRender;
use Tests\Fixtures\AdminList\MissingSort;
use Tests\Fixtures\AdminList\NoPostType;
use Tests\Fixtures\AdminList\PageColumns;
use Tests\Fixtures\AdminList\Product;
use Tests\Fixtures\AdminList\SortableWithoutKey;
use Tests\Fixtures\PostTypeFixture;

/**
 * @return list<array<string, mixed>>
 */
function discoveredAdminList(string $fixture): array
{
    $discovery = new AdminListDiscovery(new DiscoveryProblems());

    discoverFixture($discovery, $fixture);

    return array_values(iterator_to_array($discovery->getItems()));
}

/**
 * @return list<array{class: string, attribute: string, reason: string, fix: string|null}>
 */
function rejectedAdminList(string $fixture): array
{
    return rejectedProblems(fn(DiscoveryProblems $problems) => new AdminListDiscovery($problems), $fixture);
}

describe('AdminListDiscovery', function () {
    it('discovers one item per column and per filter', function () {
        $items = discoveredAdminList(Product::class);

        expect($items)->toHaveCount(6);
        expect(array_map(static fn(array $item): string => $item['attribute']::class, $items))->toBe([
            AsAdminColumn::class,
            AsAdminColumn::class,
            AsAdminColumn::class,
            AsAdminColumn::class,
            AsAdminFilter::class,
            AsAdminFilter::class,
        ]);
        expect($items[0]['className'])->toBe(Product::class);
    });

    it('ignores a class with no declarations', function () {
        expect(discoveredAdminList(PostTypeFixture::class))->toBe([]);
    });

    it('ignores an abstract class', function () {
        expect(discoveredAdminList(AbstractBase::class))->toBe([]);
    });

    it('infers the post type from #[AsPostType]', function () {
        foreach (discoveredAdminList(Product::class) as $item) {
            expect($item['postType'])->toBe('product');
        }
    });

    it('falls back to the type of #[AsTimberModel]', function () {
        expect(discoveredAdminList(Article::class)[0]['postType'])->toBe('post');
    });

    it('takes an explicit post type', function () {
        expect(discoveredAdminList(PageColumns::class)[0]['postType'])->toBe('page');
    });

    it('reports a declaration with no post type', function () {
        $problems = rejectedAdminList(NoPostType::class);

        expect($problems)->toHaveCount(1);
        expect($problems[0]['attribute'])->toBe('#[AsAdminColumn]');
        expect($problems[0]['reason'])->toContain('has no post type');
        expect($problems[0]['fix'])
            ->toBe('Declare it on a class with #[AsPostType] or #[AsTimberModel], or set postType.');
    });

    it('reports a column with nothing to show', function () {
        $problems = rejectedAdminList(EmptyColumn::class);

        expect($problems)->toHaveCount(1);
        expect($problems[0]['reason'])->toContain('no meta key and no render method');
    });

    it('reports a sortable column with nothing to sort by', function () {
        $problems = rejectedAdminList(SortableWithoutKey::class);

        expect($problems)->toHaveCount(1);
        expect($problems[0]['reason'])->toContain('no meta key and no sort method');
    });

    it('reports a render method that does not exist', function () {
        $problems = rejectedAdminList(MissingRender::class);

        expect($problems)->toHaveCount(1);
        expect($problems[0]['reason'])->toContain('names a render method totalColumn() that does not exist');
        expect($problems[0]['fix'])
            ->toBe(
                'Add `public static function totalColumn(int $postId): string` to '
                . MissingRender::class
                . ', or remove `render`.',
            );
    });

    it('reports a render method that is not static', function () {
        // Timber\Post declares a protected constructor: there is nothing to call
        // an instance method on.
        $problems = rejectedAdminList(InstanceRender::class);

        expect($problems)->toHaveCount(1);
        expect($problems[0]['reason'])->toContain('must be public static');
        expect($problems[0]['fix'])->toBe('Declare ' . InstanceRender::class . '::totalColumn() as `public static`.');
    });

    it('reports a sort method that does not exist', function () {
        $problems = rejectedAdminList(MissingSort::class);

        expect($problems)->toHaveCount(1);
        expect($problems[0]['fix'])->toContain('sortByTotal(WP_Query $query, string $order): void');
    });

    it('reports a filter with no options', function () {
        $problems = rejectedAdminList(FilterWithoutOptions::class);

        expect($problems)->toHaveCount(1);
        expect($problems[0]['attribute'])->toBe('#[AsAdminFilter]');
        expect($problems[0]['fix'])->toBe('Add `options` as value => label.');
    });

    it('reports a filter with nothing to filter by', function () {
        $problems = rejectedAdminList(FilterWithoutTarget::class);

        expect($problems)->toHaveCount(1);
        expect($problems[0]['reason'])->toContain('no meta key and no query method');
    });

    it('reports a query method that does not exist', function () {
        $problems = rejectedAdminList(MissingQuery::class);

        expect($problems)->toHaveCount(1);
        expect($problems[0]['fix'])->toContain('filterColor(WP_Query $query, string $value): void');
    });
});
