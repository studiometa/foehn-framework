<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Site;

/**
 * studiometa/foehn-places with studiometa/foehn-search in a real WordPress: the text
 * search of the locator reads the Loupe index when `place` has a search document, so a
 * typo still finds the place, and keeps its substring match when it has none.
 *
 * The starter ships neither package: CI adds them for this suite. Without them, or
 * without ddev, every test is skipped.
 */

const PLACES_SEARCH = 'wp eval-file tests/framework-smoke/fixtures/places-search.php';

/**
 * The eligible places of a text search, as the fixture prints them.
 *
 * @return array{titles: list<string>, orderby: string}
 */
function smokePlacesSearch(string $q, string $mode): array
{
    $output = (string) Site::wp(PLACES_SEARCH . ' search ' . escapeshellarg($q) . ' ' . $mode);

    return json_decode($output, true) ?? ['titles' => [], 'orderby' => '', 'output' => $output];
}

beforeAll(function () {
    if (Site::isRunning() && Site::wp(PLACES_SEARCH . ' installed') === '1') {
        Site::wp(PLACES_SEARCH . ' setup');
    }
});

afterAll(function () {
    if (Site::isRunning() && Site::wp(PLACES_SEARCH . ' installed') === '1') {
        Site::wp(PLACES_SEARCH . ' teardown');
    }
});

beforeEach(function () {
    Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.');
    Site::wp(PLACES_SEARCH . ' installed') === '1'
        || $this->markTestSkipped('studiometa/foehn-places and studiometa/foehn-search are not installed in the starter.');
});

it('finds a place with a typo through the index, in order of relevance', function () {
    expect(smokePlacesSearch('galery', 'index'))->toBe([
        'titles' => ['Smoke gallery of light'],
        'orderby' => 'post__in',
    ]);
});

it('keeps the substring match when place has no search document', function () {
    expect(smokePlacesSearch('galery', 'substring')['titles'])->toBe([]);
    expect(smokePlacesSearch('gallery', 'substring'))->toBe([
        'titles' => ['Smoke gallery of light'],
        'orderby' => 'title',
    ]);
});
