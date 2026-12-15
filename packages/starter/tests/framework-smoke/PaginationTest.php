<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Site;

/**
 * `foehn_pagination()` against the real rewrite rules and the real section request.
 *
 * The unit suite builds the links from a request URI that a test gives. What only a real
 * site shows is that the request URI WordPress and the section request leave behind
 * gives page URLs: `/page/2/` with the pretty permalinks of the starter, the query string
 * as it was written, and no `foehn_sections` in a link of a section response.
 *
 * The starter's archive renders the `posts` section with the pagination of the main
 * query, so the home page, with the blog as front page, is the page under test.
 */

beforeAll(function () {
    if (!Site::isRunning()) {
        return;
    }

    $GLOBALS['foehn_smoke_pagination_options'] = [];

    foreach (['show_on_front' => 'posts', 'posts_per_page' => '1'] as $option => $value) {
        $GLOBALS['foehn_smoke_pagination_options'][$option] = Site::wp('wp option get ' . $option);
        Site::wp(sprintf('wp option update %s %s', $option, escapeshellarg($value)));
    }

    // Three posts, so page 2 has a previous and a next page, whatever else the site has.
    $GLOBALS['foehn_smoke_pagination_posts'] = array_map(
        static fn(int $n): int => (int) Site::wp(sprintf(
            'wp post create --post_status=publish --post_title=%s --porcelain',
            escapeshellarg('Smoke pagination ' . $n),
        )),
        [1, 2, 3],
    );
});

afterAll(function () {
    if (!Site::isRunning()) {
        return;
    }

    /** @var list<int> $posts */
    $posts = $GLOBALS['foehn_smoke_pagination_posts'] ?? [];

    if ($posts !== []) {
        Site::wp('wp post delete ' . implode(' ', $posts) . ' --force');
    }

    /** @var array<string, string|null> $options */
    $options = $GLOBALS['foehn_smoke_pagination_options'] ?? [];

    foreach ($options as $option => $value) {
        if (is_string($value) && $value !== '') {
            Site::wp(sprintf('wp option update %s %s', $option, escapeshellarg($value)));
        }
    }
});

beforeEach(function () {
    Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.');
});

/**
 * The `href` of every link of the pagination in a body.
 *
 * @return list<string>
 */
function paginationLinks(string $body): array
{
    $start = strpos($body, '<nav class="pagination"');

    if ($start === false) {
        return [];
    }

    $nav = substr($body, $start, (int) strpos($body, '</nav>', $start) - $start);
    preg_match_all('/href="([^"]*)"/', $nav, $matches);

    return array_map(static fn(string $href): string => html_entity_decode($href), $matches[1]);
}

it('links the pages of the main query with pretty permalinks', function () {
    $response = smokeGet('/page/2/');
    $home = (string) Site::url();

    expect($response->status)->toBe(200, $response->describe());
    expect(paginationLinks($response->body))->toContain($home . '/')->toContain($home . '/page/3/');
    expect($response->body)->toContain('aria-current="page"');
});

it('keeps the query string of the request as it was written', function () {
    $links = paginationLinks(smokeGet('/?smoke-filter=a,b')->body);

    expect($links)->toContain(Site::url() . '/page/2/?smoke-filter=a,b');
});

it('asks for the posts section through params, and links to page URLs', function () {
    $body = smokeGet('/page/2/')->body;

    expect($body)->toContain('data-option-params="{&quot;foehn_sections&quot;:&quot;posts&quot;}"');
    expect($body)->not->toContain('data-option-src');
});

it('builds page URLs without foehn_sections in a section response', function () {
    $response = smokeGet('/page/2/?foehn_sections=posts');
    $links = paginationLinks($response->body);

    expect($response->status)->toBe(200, $response->describe());
    expect($response->body)->toContain('id="foehn-section-posts"')->not->toContain('<html');
    expect($links)->not->toBeEmpty();
    expect($links)->toContain(Site::url() . '/page/3/');

    foreach ($links as $link) {
        expect($link)->not->toContain('foehn_sections');
    }
});
