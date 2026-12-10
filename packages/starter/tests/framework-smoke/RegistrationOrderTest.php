<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Site;

/**
 * The registration order of #[AsPostType], #[AsTaxonomy] and #[AsMenu], in a real WordPress.
 *
 * The unit suite reads the calls to stubs. Only a real site shows the order that
 * WordPress keeps, which is the order of the admin menu and of the menu locations.
 */

beforeEach(function () {
    Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.');
});

it('registers by order, then by class name, whatever the order of discovery', function () {
    $output = (string) Site::wp('wp eval-file tests/framework-smoke/fixtures/registration-order.php');
    $result = json_decode($output, true);

    expect($result)->toBeArray($output);

    $expected = ['smoke_order_first', 'smoke_order_alpha', 'smoke_order_zebra'];

    expect($result['postTypes'])->toBe($expected);
    expect($result['taxonomies'])->toBe($expected);
    expect($result['menus'])->toBe($expected);
});
