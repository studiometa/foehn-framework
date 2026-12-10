<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Client;
use Studiometa\Foehn\Smoke\Support\Site;

/**
 * studiometa/foehn-places with studiometa/foehn-search in a real WordPress: the text
 * search of the locator reads the Loupe index when `place` has a search document, so a
 * typo still finds the place, and keeps its substring match when it has none. The
 * suggestions endpoint gives the places only with `post_type=place`, and the locator
 * template gets their URL through the `foehn/search/suggestions_url` filter.
 *
 * The starter ships neither package: CI adds them for this suite. Without them, or
 * without ddev, every test is skipped.
 */

const PLACES_SEARCH = 'wp eval-file tests/framework-smoke/fixtures/places-search.php';

const PLACES_SEARCH_DOCUMENT = 'web/wp-content/mu-plugins/smoke-places-search-document.php';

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
    if (Site::isRunning() && is_file(Site::path(PLACES_SEARCH_DOCUMENT))) {
        unlink(Site::path(PLACES_SEARCH_DOCUMENT));
    }

    if (Site::isRunning() && Site::wp(PLACES_SEARCH . ' installed') === '1') {
        Site::wp(PLACES_SEARCH . ' teardown');
    }
});

beforeEach(function () {
    Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.');
    Site::wp(PLACES_SEARCH . ' installed') === '1'
        || $this->markTestSkipped(
            'studiometa/foehn-places and studiometa/foehn-search are not installed in the starter.',
        );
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

it('gives the locator template the place suggestions URL only when place has a search document', function () {
    expect(Site::wp(PLACES_SEARCH . ' suggestions-url none'))->toBe('null');
    expect(Site::wp(PLACES_SEARCH . ' suggestions-url index'))
        ->toContain('foehn-search/v1/suggestions')
        ->toContain('post_type=place')
        ->toContain('lang=');
});

it('suggests the places only through the REST endpoint with post_type=place', function () {
    // The index holds the smoke places: the index mode rebuilds it.
    smokePlacesSearch('galery', 'index');
    // Over HTTP, `place` has its search document through a mu-plugin.
    copy(__DIR__ . '/fixtures/places-search-document.php', Site::path(PLACES_SEARCH_DOCUMENT));

    try {
        $endpoint = Site::url() . '/wp-json/foehn-search/v1/suggestions?q=galery';
        $places = Client::get($endpoint . '&post_type=place');
        $suggestions = json_decode($places->body, true);

        expect($places->status)->toBe(200, $places->body);
        expect(array_column(is_array($suggestions) ? $suggestions : [], 'title'))->toBe(['Smoke gallery of light']);
        expect(array_unique(array_column($suggestions, 'type')))->toBe(['place']);
        expect($places->header('Cache-Control'))->toBe('public, max-age=300');

        $other = Client::get($endpoint . '&post_type=attachment');

        expect($other->status)->toBe(400, $other->body);
        expect($other->header('Cache-Control'))->not->toBe('public, max-age=300');
    } finally {
        unlink(Site::path(PLACES_SEARCH_DOCUMENT));
    }
});
