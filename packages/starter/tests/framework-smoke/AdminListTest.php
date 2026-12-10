<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Site;

/**
 * The columns and filters of #[AsAdminColumn] and #[AsAdminFilter], in a real WordPress.
 *
 * The unit suite calls the callbacks over stubs. Only a real site runs
 * `WP_Posts_List_Table`, which reads the columns through its hooks, and a real
 * `WP_Query`, whose SQL must keep a post with no value in a sorted list.
 */

beforeEach(function () {
    Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.');
});

it('shows the column, the dropdown, and filters and sorts the list', function () {
    $output = (string) Site::wp('wp eval-file tests/framework-smoke/fixtures/admin-list.php');
    $result = json_decode($output, true);

    expect($result)->toBeArray($output);

    // Before the date column, as WordPress places the columns of plugins.
    $headers = $result['headers'];
    expect($headers)->toContain('smoke_price');
    expect(array_search('smoke_price', $headers, true))->toBe(array_search('date', $headers, true) - 1);
    expect($result['sortable'])->toBe(['smoke_price']);
    expect($result['cell'])->toBeTrue();
    expect($result['dropdown'])->toBeTrue();

    // The dropdown keeps the posts whose meta is the selected value.
    expect($result['filtered'])->toBe(['Smoke A', 'Smoke C']);
    // A value that is not an option filters nothing.
    expect($result['unknown'])->toBe(['Smoke A', 'Smoke B', 'Smoke C']);
    // As numbers, 5 before 30. The post with no price stays in the list, first
    // in ascending order and last in descending order.
    expect($result['ascending'])->toBe(['Smoke C', 'Smoke B', 'Smoke A']);
    expect($result['descending'])->toBe(['Smoke A', 'Smoke B', 'Smoke C']);
});
