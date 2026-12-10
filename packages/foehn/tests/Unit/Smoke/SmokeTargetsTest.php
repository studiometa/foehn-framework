<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\SmokeSources;
use Studiometa\Foehn\Smoke\SmokeTargets;

describe('SmokeTargets', function () {
    it('lists the home page, the post types, the taxonomies, the templates and the routes, each URL once', function () {
        $targets = SmokeTargets::from(new SmokeSources(
            home: 'https://acme.test/',
            archives: ['post' => 'https://acme.test/', 'product' => 'https://acme.test/products/'],
            posts: ['post' => 'https://acme.test/hello/', 'page' => 'https://acme.test/about/'],
            terms: ['category' => 'https://acme.test/category/news/'],
            templates: [
                '404' => ['url' => 'https://acme.test/foehn-not-found/', 'noUrl' => null],
                'page' => ['url' => 'https://acme.test/about/', 'noUrl' => null],
            ],
            rewriteRules: ['^sitemap\.xml$', '^shop/?$', '^items/(\d+)/?$'],
            restRoutes: [
                ['route' => '/acme/v1/items', 'methods' => 'GET'],
                ['route' => '/acme/v1/items/(?P<id>\d+)', 'methods' => 'GET'],
                ['route' => '/acme/v1/orders', 'methods' => 'POST'],
            ],
            restBase: 'https://acme.test/wp-json/',
        ));

        expect($targets->targets)->toBe([
            ['url' => 'https://acme.test/', 'source' => 'home'],
            ['url' => 'https://acme.test/products/', 'source' => 'archive of product'],
            ['url' => 'https://acme.test/hello/', 'source' => 'recent post'],
            ['url' => 'https://acme.test/about/', 'source' => 'recent page'],
            ['url' => 'https://acme.test/category/news/', 'source' => 'term of category'],
            ['url' => 'https://acme.test/foehn-not-found/', 'source' => 'template 404'],
            ['url' => 'https://acme.test/sitemap.xml', 'source' => 'rewrite rule ^sitemap\.xml$'],
            ['url' => 'https://acme.test/shop/', 'source' => 'rewrite rule ^shop/?$'],
            ['url' => 'https://acme.test/wp-json/acme/v1/items', 'source' => 'REST route /acme/v1/items'],
        ]);
        expect($targets->skipped)->toBe([
            ['source' => 'rewrite rule ^items/(\d+)/?$', 'reason' => 'the rule has a parameter'],
            ['source' => 'REST route /acme/v1/items/(?P<id>\d+)', 'reason' => 'the route has a parameter'],
            ['source' => 'REST route /acme/v1/orders', 'reason' => 'the route does not answer GET'],
        ]);
    });

    it('skips a template that no sample URL renders, with the reason inspect gives', function () {
        $targets = SmokeTargets::from(new SmokeSources(home: 'https://acme.test/', templates: [
            'page-contact' => ['url' => null, 'noUrl' => 'The newest published post of each type does not render it.'],
        ]));

        expect($targets->targets)->toBe([['url' => 'https://acme.test/', 'source' => 'home']]);
        expect($targets->skipped)->toBe([
            [
                'source' => 'template page-contact',
                'reason' => 'The newest published post of each type does not render it.',
            ],
        ]);
    });

    it('reads the path of a rewrite rule with no parameter', function (string $regex, ?string $path) {
        expect(SmokeTargets::rewritePath($regex))->toBe($path);
    })->with([
        'a path' => ['^shop/?$', '/shop/'],
        'no trailing slash' => ['^feed\.json$', '/feed.json'],
        'no anchors' => ['events/calendar/?', '/events/calendar/'],
        'a capture group' => ['^shop/([^/]+)/?$', null],
        'any character' => ['^shop.json$', null],
        'an alternation' => ['^(shop|store)/?$', null],
        'a quantifier' => ['^shop/page/[0-9]+/?$', null],
    ]);

    it('skips a REST route with a parameter or with no GET method', function (
        string $route,
        string $methods,
        ?string $reason,
    ) {
        expect(SmokeTargets::restSkipReason($route, $methods))->toBe($reason);
    })->with([
        'GET' => ['/acme/v1/items', 'GET', null],
        'GET and POST' => ['/acme/v1/items', 'GET, POST', null],
        'POST' => ['/acme/v1/items', 'POST', 'the route does not answer GET'],
        'a named group' => ['/acme/v1/items/(?P<id>\d+)', 'GET', 'the route has a parameter'],
    ]);
});

describe('SmokeSources', function () {
    it('reads the URLs of the site from WordPress and from discovery', function () {
        wp_stub_reset();
        $GLOBALS['wp_stub_home_url'] = 'https://acme.test';
        $GLOBALS['wp_stub_archive_links'] = ['post' => 'https://acme.test/blog/'];
        $hello = new WP_Post();
        $hello->ID = 4;
        $hello->post_name = 'hello';
        $GLOBALS['wp_stub_get_posts'] = static fn(array $args): array => $args['post_type'] === 'post' ? [$hello] : [];
        $news = new WP_Term();
        $news->slug = 'news';
        $news->taxonomy = 'category';
        $aside = new WP_Term();
        $aside->slug = 'post-format-aside';
        $aside->taxonomy = 'post_format';
        // A post format is public, but it is not a page of the site.
        $GLOBALS['wp_stub_public_taxonomies'] = ['post_format'];
        $GLOBALS['wp_stub_terms'] = ['category' => [$news], 'post_format' => [$aside]];

        try {
            $sources = SmokeSources::fromWordPress(testDiscoveryRunner(
                bootTestContainer(),
                testFixturePath('InspectApp'),
            ));
        } finally {
            tearDownTestContainer();
        }

        expect($sources->home)->toBe('https://acme.test/');
        expect($sources->archives)->toBe(['post' => 'https://acme.test/blog/']);
        expect($sources->posts)->toBe(['post' => 'https://acme.test/hello/']);
        expect($sources->terms)->toBe(['category' => 'https://acme.test/category/news/']);
        // The templates the controllers claim, with the URLs `wp foehn inspect` gives.
        expect(array_keys($sources->templates))->toEqualCanonicalizing([
            'single-product',
            'archive-product',
            'taxonomy-brand',
        ]);
        expect($sources->templates['single-product'])->toHaveKeys(['url', 'noUrl']);
        // The image transforms of Føhn have a rule of their own, with a parameter.
        expect($sources->rewriteRules)->toContain('^webhook/stripe/?$', '^_image/(.+)$');
        // The packages of the monorepo bring routes of their own: the project's are there too.
        expect($sources->restRoutes)
            ->toContain(
                ['route' => '/shop/v1/products', 'methods' => 'GET'],
                ['route' => '/shop/v1/products', 'methods' => 'POST'],
                ['route' => '/foehn/v1/browser-errors', 'methods' => 'POST'],
            );
        expect($sources->restBase)->toBe('https://acme.test/wp-json/');
    });
});
