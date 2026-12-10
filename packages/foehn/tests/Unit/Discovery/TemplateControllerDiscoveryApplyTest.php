<?php

declare(strict_types=1);

use Studiometa\Foehn\Discovery\TemplateControllerDiscovery;
use Studiometa\Foehn\Trace\RequestTrace;
use Tests\Fixtures\SinglePostTemplateControllerFixture;
use Tests\Fixtures\TemplateControllerFixture;

beforeEach(function () {
    $this->location = testDiscoveryLocation();
    wp_stub_reset();
    bootTestContainer();
    $this->discovery = testTemplateControllerDiscovery();
});

afterEach(fn() => tearDownTestContainer());

describe('TemplateControllerDiscovery apply', function () {
    it('registers template_include filter', function () {
        $this->discovery->discover(
            $this->location,
            new \Tempest\Reflection\ClassReflector(TemplateControllerFixture::class),
        );
        $this->discovery->apply();

        $filters = wp_stub_get_calls('add_filter');

        expect($filters)->toHaveCount(1);
        expect($filters[0]['args']['hook'])->toBe('template_include');
        expect($filters[0]['args']['priority'])->toBe(5);
    });

    it('passes through when no controller matches', function () {
        $this->discovery->discover(
            $this->location,
            new \Tempest\Reflection\ClassReflector(TemplateControllerFixture::class),
        );
        $this->discovery->apply();

        // 404 is not in the fixture's templates (single, page)
        $GLOBALS['wp_stub_template'] = '404';

        $result = $this->discovery->handleTemplateInclude('/path/to/404.php');

        expect($result)->toBe('/path/to/404.php');
    });

    it('leaves an oEmbed request to WordPress, which renders its embed template', function () {
        $this->discovery->discover(
            $this->location,
            new \Tempest\Reflection\ClassReflector(TemplateControllerFixture::class),
        );
        $this->discovery->apply();

        // The fixture claims `single`: an embed of a post is a single post too.
        $GLOBALS['wp_stub_template'] = 'single';
        wp_stub_set_conditional('is_embed', true);

        expect($this->discovery->handleTemplateInclude('/wp/wp-includes/theme-compat/embed.php'))
            ->toBe('/wp/wp-includes/theme-compat/embed.php');
    });

    it('lets a project skip the controllers for one request with a filter', function () {
        $this->discovery->discover(
            $this->location,
            new \Tempest\Reflection\ClassReflector(TemplateControllerFixture::class),
        );
        $this->discovery->apply();

        $GLOBALS['wp_stub_template'] = 'page';
        $seen = [];
        add_filter(
            'foehn/template_controller/skip',
            function (bool $skip, string $template, string $controller) use (&$seen): bool {
                $seen = [$skip, $template, $controller];

                return true;
            },
            10,
            3,
        );

        // Without the filter, the controller would run and need Timber::context().
        expect($this->discovery->handleTemplateInclude('/theme/page.php'))->toBe('/theme/page.php');
        expect($seen)->toBe([false, 'page', TemplateControllerFixture::class]);
    });

    it('hands WordPress a template file that runs the controller, so WordPress includes it', function () {
        $this->discovery->discover(
            $this->location,
            new \Tempest\Reflection\ClassReflector(TemplateControllerFixture::class),
        );
        $this->discovery->apply();

        $GLOBALS['wp_stub_template'] = 'page';

        // Nothing is rendered yet: the controller would need Timber::context().
        $file = $this->discovery->handleTemplateInclude('/theme/page.php');

        expect($file)->toBe(TemplateControllerDiscovery::TEMPLATE);
        // WordPress includes only a readable `.php` file, after realpath().
        expect(realpath($file))->toEndWith('/resources/templates/template-controller.php');
    });

    it('registers filter even when no items discovered', function () {
        $this->discovery->apply();

        $filters = wp_stub_get_calls('add_filter');

        // Still registers template_include even with no items (it checks at runtime)
        expect($filters)->toHaveCount(1);
    });

    it('tells the request context the template it matched and the controller that handles it', function () {
        $context = new RequestTrace();
        $discovery = testTemplateControllerDiscovery(requestTrace: $context);
        $discovery->discover($this->location, new \Tempest\Reflection\ClassReflector(TemplateControllerFixture::class));
        $discovery->apply();

        $GLOBALS['wp_stub_template'] = 'page';

        $discovery->handleTemplateInclude('/index.php');

        expect($context->toArray()['template'])->toBe('page');
        expect($context->toArray()['controller'])->toBe(TemplateControllerFixture::class);

        $GLOBALS['wp_stub_template'] = '404';
        $discovery->handleTemplateInclude('/index.php');

        expect($context->toArray()['template'])->toBe('404');
        expect($context->toArray()['controller'])->toBeNull();
    });

    it('matches single-post for a post of type post when a controller claims it', function () {
        $context = new RequestTrace();
        $discovery = testTemplateControllerDiscovery(requestTrace: $context);
        $discovery->discover($this->location, new \Tempest\Reflection\ClassReflector(TemplateControllerFixture::class));
        $discovery->discover(
            $this->location,
            new \Tempest\Reflection\ClassReflector(SinglePostTemplateControllerFixture::class),
        );
        $discovery->apply();

        $post = new WP_Post();
        $post->ID = 1;
        $post->post_name = 'hello';
        $GLOBALS['wp_stub_queried_object'] = $post;
        $GLOBALS['wp_stub_template'] = 'single';

        $discovery->handleTemplateInclude('/index.php');

        expect($context->toArray()['template'])->toBe('single-post');
        expect($context->toArray()['controller'])->toBe(SinglePostTemplateControllerFixture::class);

        // Another post type has no `single-post`: it falls back to `single`.
        $GLOBALS['wp_stub_post_type'] = 'product';
        $discovery->handleTemplateInclude('/index.php');

        expect($context->toArray()['template'])->toBe('single');
        expect($context->toArray()['controller'])->toBe(TemplateControllerFixture::class);
    });

    // Note: Full handleTemplateInclude tests with controller execution require
    // Timber::context() which needs a full WordPress environment.
    // Integration tests should be done in a WordPress test suite.
});
