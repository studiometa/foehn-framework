<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Site;

/**
 * `DeletedMediaPurge` in a real WordPress.
 *
 * The unit suite gives the purge an attachment through stubs. Only a real site shows
 * that `delete_attachment` still gives the metadata of each size, and that the purge
 * waits for `shutdown`, after WordPress deleted the files.
 */

/**
 * @return array{keys: list<string>, afterDelete: list<bool>, afterShutdown: list<bool>, directory: string|null}|null
 */
function proxyCachePurge(): ?array
{
    $output = Site::wp('wp eval-file tests/framework-smoke/fixtures/proxy-cache-purge.php');

    return $output === null ? null : json_decode($output, true);
}

beforeEach(function () {
    Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.');
});

it('lists the files of a deleted attachment from its real metadata', function () {
    expect(proxyCachePurge()['keys'] ?? null)->toBe([
        'uploads/foehn-smoke/photo-scaled.jpg',
        'uploads/foehn-smoke/photo.jpg',
        'uploads/foehn-smoke/photo-150x150.jpg',
    ]);
});

it('purges the nginx cache files at shutdown, not on delete', function () {
    $result = proxyCachePurge();

    expect($result['afterDelete'] ?? null)->toBe([true, true, true]);
    expect($result['afterShutdown'] ?? null)->toBe([false, false, false]);
});

it('purges nothing outside production in the starter', function () {
    $result = proxyCachePurge();

    expect($result)->toBeArray();
    expect($result['directory'])->toBeNull();
});
