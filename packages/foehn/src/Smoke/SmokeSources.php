<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Smoke;

use Studiometa\Foehn\Attributes\AsRestRoute;
use Studiometa\Foehn\Attributes\AsRewriteRule;
use Studiometa\Foehn\Discovery\DiscoveryRunner;
use Studiometa\Foehn\Discovery\RestRouteDiscovery;
use Studiometa\Foehn\Discovery\RewriteRuleDiscovery;
use Studiometa\Foehn\Discovery\TemplateControllerDiscovery;
use Studiometa\Foehn\Discovery\TemplateControllerMap;
use Studiometa\Foehn\Inspect\TestUrls;
use WP_Post;
use WP_Term;

/**
 * What `wp foehn smoke` reads from the site to build its list of URLs: the content of
 * WordPress and what Føhn discovered. Plain values, so `SmokeTargets` can be tested
 * without WordPress.
 */
final readonly class SmokeSources
{
    /**
     * @param string $home The URL of the home page
     * @param array<string, string> $archives The archive URL of each public post type that has one
     * @param array<string, string> $posts The URL of the most recent post of each public post type
     * @param array<string, string> $terms The URL of one term of each public taxonomy
     * @param array<string, array{url: string|null, noUrl: string|null}> $templates A URL that renders each template a controller claims, or why there is none, as `wp foehn inspect` gives them
     * @param list<string> $rewriteRules The regex of each `#[AsRewriteRule]`
     * @param list<array{route: string, methods: string}> $restRoutes The full route (`/acme/v1/items`) and the methods of each `#[AsRestRoute]`
     * @param string $restBase The URL of the REST API, as `rest_url()` gives it
     */
    public function __construct(
        public string $home,
        public array $archives = [],
        public array $posts = [],
        public array $terms = [],
        public array $templates = [],
        public array $rewriteRules = [],
        public array $restRoutes = [],
        public string $restBase = '',
    ) {}

    /**
     * Read the sources from WordPress and from the discovery of the site.
     */
    public static function fromWordPress(DiscoveryRunner $runner): self
    {
        $discoveries = $runner->getDiscoveries();
        $archives = [];
        $posts = [];
        $terms = [];

        foreach (get_post_types(['public' => true]) as $type) {
            if ($type === 'attachment') {
                continue;
            }

            $archive = get_post_type_archive_link($type);

            if (is_string($archive) && $archive !== '') {
                $archives[$type] = $archive;
            }

            $post = self::firstPost($type);

            if ($post !== null) {
                $posts[$type] = $post;
            }
        }

        foreach (get_taxonomies(['public' => true]) as $taxonomy) {
            if ($taxonomy === 'post_format') {
                continue;
            }

            $found = get_terms(['taxonomy' => $taxonomy, 'number' => 1, 'hide_empty' => true]);
            $term = is_array($found) ? $found[0] ?? null : null;
            $link = $term instanceof WP_Term ? get_term_link($term) : false;

            if (is_string($link)) {
                $terms[$taxonomy] = $link;
            }
        }

        // The URLs `wp foehn inspect` gives: a sample request that each claimed
        // template renders, such as `/foehn-not-found/` for `404`.
        $controllers = TemplateControllerMap::fromItems(
            ($discoveries[TemplateControllerDiscovery::class] ?? null)?->getItems() ?? [],
        );
        $urls = TestUrls::sample($controllers);
        $templates = [];

        foreach ($controllers->claims() as $claim) {
            $templates[$claim['template']] = $urls->of($claim['template']);
        }

        $rewriteRules = [];

        foreach (($discoveries[RewriteRuleDiscovery::class] ?? null)?->getItems() ?? [] as $item) {
            $attribute = $item['attribute'] ?? null;

            if ($attribute instanceof AsRewriteRule) {
                $rewriteRules[] = $attribute->regex;
            }
        }

        $restRoutes = [];

        foreach (($discoveries[RestRouteDiscovery::class] ?? null)?->getItems() ?? [] as $item) {
            $attribute = $item['attribute'] ?? null;

            if ($attribute instanceof AsRestRoute) {
                $restRoutes[] = [
                    'route' => '/' . trim($attribute->namespace, '/') . '/' . ltrim($attribute->route, '/'),
                    'methods' => $attribute->method,
                ];
            }
        }

        return new self(home_url('/'), $archives, $posts, $terms, $templates, $rewriteRules, $restRoutes, rest_url());
    }

    /**
     * The URL of the most recent published post that matches the arguments.
     *
     */
    private static function firstPost(string $postType): ?string
    {
        // The stubs type `post_status` as a list only, but WordPress also takes a string.
        // @mago-expect analysis:possibly-invalid-argument
        $posts = get_posts([
            'post_type' => $postType,
            'post_status' => 'publish',
            'numberposts' => 1,
            'orderby' => 'date',
            'order' => 'DESC',
            // A password-protected post shows its form only: it tests little.
            'has_password' => false,
        ]);
        $post = $posts[0] ?? null;
        $link = $post instanceof WP_Post ? get_permalink($post) : false;

        return is_string($link) && $link !== '' ? $link : null;
    }
}
