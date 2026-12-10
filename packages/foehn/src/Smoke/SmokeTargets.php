<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Smoke;

/**
 * The URLs `wp foehn smoke` requests, and the routes it skips, with the reason.
 *
 * In this order, each URL once:
 *
 * 1. the home page;
 * 2. the archive, then the most recent post, of each public post type;
 * 3. one term of each public taxonomy;
 * 4. a URL of each template a controller claims, as `wp foehn inspect` gives it: the
 *    `404` and `search` controllers add a missing page and a search;
 * 5. each rewrite rule with no parameter;
 * 6. each GET REST route with no parameter.
 *
 * A rewrite rule or a REST route with a parameter is skipped: the command cannot
 * choose a value for it.
 */
final readonly class SmokeTargets
{
    /**
     * @param list<array{url: string, source: string}> $targets
     * @param list<array{source: string, reason: string}> $skipped
     */
    private function __construct(
        public array $targets,
        public array $skipped,
    ) {}

    public static function from(SmokeSources $sources): self
    {
        /** @var array<string, string> $urls The source of each URL, by URL */
        $urls = [$sources->home => 'home'];
        $skipped = [];

        foreach ($sources->archives as $type => $url) {
            $urls[$url] ??= 'archive of ' . $type;
        }

        foreach ($sources->posts as $type => $url) {
            $urls[$url] ??= 'recent ' . $type;
        }

        foreach ($sources->terms as $taxonomy => $url) {
            $urls[$url] ??= 'term of ' . $taxonomy;
        }

        foreach ($sources->templates as $template => $found) {
            if ($found['url'] === null) {
                $skipped[] = ['source' => 'template ' . $template, 'reason' => (string) $found['noUrl']];

                continue;
            }

            $urls[$found['url']] ??= 'template ' . $template;
        }

        foreach ($sources->rewriteRules as $regex) {
            $path = self::rewritePath($regex);

            if ($path === null) {
                $skipped[] = ['source' => 'rewrite rule ' . $regex, 'reason' => 'the rule has a parameter'];

                continue;
            }

            $urls[rtrim($sources->home, '/') . $path] ??= 'rewrite rule ' . $regex;
        }

        foreach ($sources->restRoutes as $route) {
            $reason = self::restSkipReason($route['route'], $route['methods']);

            if ($reason !== null) {
                $skipped[] = ['source' => 'REST route ' . $route['route'], 'reason' => $reason];

                continue;
            }

            $urls[rtrim($sources->restBase, '/') . $route['route']] ??= 'REST route ' . $route['route'];
        }

        $targets = [];

        foreach ($urls as $url => $source) {
            $targets[] = ['url' => $url, 'source' => $source];
        }

        return new self($targets, $skipped);
    }

    /**
     * The path a rewrite rule matches, or null when the rule has a parameter.
     *
     * `^feed\.xml$` gives `/feed.xml`, `^shop/?$` gives `/shop/`. A capture group, a
     * class, a quantifier or an alternation is a parameter.
     */
    public static function rewritePath(string $regex): ?string
    {
        $path = preg_replace('/^\^/', '', $regex) ?? $regex;
        $path = preg_replace('/\$$/', '', $path) ?? $path;
        $slash = str_ends_with($path, '/?') || str_ends_with($path, '/');
        $path = rtrim(preg_replace('/\/\?$/', '', $path) ?? $path, '/');
        $path = str_replace(['\\.', '\\-', '\\/'], ['.', '-', '/'], $path);

        if (preg_match('/[()\[\]{}*+?|\\\\^$]/', $path) === 1 || preg_match('/(?<!\\\\)\./', $regex) === 1) {
            return null;
        }

        return '/' . ltrim($path, '/') . ($slash && $path !== '' ? '/' : '');
    }

    /**
     * Why a REST route is skipped, or null when the command requests it.
     */
    public static function restSkipReason(string $route, string $methods): ?string
    {
        $accepted = array_map(trim(...), explode(',', strtoupper($methods)));

        if (!in_array('GET', $accepted, true)) {
            return 'the route does not answer GET';
        }

        if (preg_match('/[()\[\]{}*+?|\\\\^$]/', $route) === 1) {
            return 'the route has a parameter';
        }

        return null;
    }
}
