<?php

declare(strict_types=1);

use Studiometa\Foehn\Search\Config\SearchConfig;
use Studiometa\Foehn\Search\Languages;
use Studiometa\Foehn\Search\Rest\SuggestionsEndpoint;
use Studiometa\Foehn\Search\SearchDocuments;
use Studiometa\Foehn\Search\Tests\Fixtures\PostDocumentFixture;

beforeEach(function () {
    requiresLoupe();
    wp_stub_reset();
    $GLOBALS['pll_stub_languages'] = ['en' => 'English', 'fr' => 'Français'];
    $GLOBALS['pll_stub_current'] = 'en';
    $this->index = testSearchIndex($this->directory);
    $this->index->saveMany('en', [
        ['id' => 1, 'post_type' => 'post', 'title' => 'Bread'],
        ['id' => 2, 'post_type' => 'post', 'title' => 'Bread rolls'],
        ['id' => 4, 'post_type' => 'place', 'title' => 'Bread bakery'],
    ]);
    $this->index->save('fr', ['id' => 3, 'post_type' => 'page', 'title' => 'Pain']);
    searchPost(3, ['post_name' => 'pain']);
    searchPost(4, ['post_name' => 'bread-bakery']);
    $this->documents = new SearchDocuments();
    $this->documents->register('post', PostDocumentFixture::class);
    $this->documents->register('place', PostDocumentFixture::class);
    $this->endpoint = new SuggestionsEndpoint(
        $this->index,
        new Languages(),
        new SearchConfig(suggestions: 1),
        $this->documents,
    );
});

afterEach(function () {
    removeDirectory($this->directory ?? null);
});

/**
 * @param array<string, string> $params
 */
function suggestionsRequest(array $params): WP_REST_Request
{
    $request = new WP_REST_Request('GET', '/foehn-search/v1/suggestions');

    foreach ($params as $name => $value) {
        $request->set_param($name, $value);
    }

    return $request;
}

it('suggests the best matches, as many as the config says, with a short Cache-Control', function () {
    $response = $this->endpoint->suggestions(suggestionsRequest(['q' => 'bread']));

    expect($response->get_data())->toHaveCount(1);
    expect($response->get_data()[0])->toHaveKeys(['id', 'title', 'type', 'url']);
    expect($response->get_headers())->toBe(['Cache-Control' => 'public, max-age=300']);
});

it('suggests in the language the request names', function () {
    expect($this->endpoint->suggestions(suggestionsRequest(['q' => 'pain', 'lang' => 'fr']))->get_data())->toBe([
        ['id' => 3, 'title' => 'Pain', 'type' => 'page', 'url' => home_url('/pain/')],
    ]);
});

it('suggests in the current language when the request names an unknown one', function () {
    expect($this->endpoint->suggestions(suggestionsRequest(['q' => 'pain', 'lang' => 'de']))->get_data())->toBe([]);
});

it('suggests only the posts of the post type the request names', function () {
    $response = $this->endpoint->suggestions(suggestionsRequest(['q' => 'bread', 'post_type' => 'place']));

    expect($response->get_data())->toBe([
        ['id' => 4, 'title' => 'Bread bakery', 'type' => 'place', 'url' => home_url('/bread-bakery/')],
    ]);
    expect($response->get_headers())->toBe(['Cache-Control' => 'public, max-age=300']);
});

it('answers 400, with no Cache-Control, to a post type that is not searchable', function () {
    $error = $this->endpoint->suggestions(suggestionsRequest(['q' => 'pain', 'post_type' => 'page']));

    expect($error)->toBeInstanceOf(WP_Error::class);
    expect($error->get_error_code())->toBe('rest_invalid_param');
    expect($error->get_error_data())->toBe(['status' => 400]);
});

it('gives the suggestions URL of a searchable post type, in the current language', function () {
    $GLOBALS['pll_stub_current'] = 'fr';

    expect($this->endpoint->url('place'))
        ->toBe('http://example.com/wp-json/foehn-search/v1/suggestions?post_type=place&lang=fr')
        ->and($this->endpoint->url('page'))
        ->toBeNull();
});
