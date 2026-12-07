<?php

declare(strict_types=1);

use Studiometa\Foehn\Errors\BrowserEntries;

const BROWSER_DIST = 'https://site.test/wp-content/themes/theme/dist/';

const CHROME = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

/**
 * A report as the collector sends it.
 *
 * @param list<array<string, mixed>> $entries
 * @return array<string, mixed>
 */
function browserReport(array $entries, string $url = 'https://site.test/about/?utm=1#top'): array
{
    return ['url' => $url, 'build' => 'abc12345', 'entries' => $entries];
}

/**
 * An uncaught error whose stack is in the theme's bundle.
 *
 * @return array<string, mixed>
 */
function bundleError(
    string $message = 'Cannot read properties of undefined (reading 3)',
    string $hash = 'B1x_9aQz',
): array {
    return [
        'type' => 'error',
        'name' => 'TypeError',
        'message' => $message,
        'source' => '',
        'stack' =>
            "TypeError: {$message}\n"
                . "    at render (https://site.test/wp-content/themes/theme/dist/assets/app-{$hash}.js:1:2345)\n"
                . "    at https://site.test/wp-content/themes/theme/dist/assets/app-{$hash}.js:1:99\n"
                . '    at chrome-extension://abc/content.js:3:4',
        'count' => 2,
    ];
}

describe('BrowserEntries', function () {
    beforeEach(function () {
        $this->entries = new BrowserEntries(['site.test', 'site.fr'], BROWSER_DIST);
    });

    it('keeps an error of the theme bundle, with its own frames, the page URL without its query and the build', function () {
        $entries = $this->entries->fromPayload(browserReport([bundleError()]), CHROME);

        expect($entries)->toHaveCount(1);
        expect($entries[0])->toMatchArray([
            'level' => 'error',
            'class' => 'TypeError',
            'message' => 'Cannot read properties of undefined (reading 3)',
            'file' => 'dist/assets/app-B1x_9aQz.js',
            'line' => 1,
            'stack' => [
                'dist/assets/app-B1x_9aQz.js:1:2345 render()',
                'dist/assets/app-B1x_9aQz.js:1:99',
                '+1 other frame',
            ],
            'url' => 'https://site.test/about/',
            'count' => 2,
            'build' => 'abc12345',
            'browser' => 'Chrome 131',
        ]);
        expect($entries[0]['fingerprint'])->toMatch('/^[0-9a-f]{8}$/');
    });

    it('gives the same fingerprint to one error in two builds, and with other numbers', function () {
        $first = $this->entries->fromPayload(browserReport([bundleError('Index 3 out of range')]), CHROME);
        $second = $this->entries->fromPayload(browserReport([bundleError(
            'Index 12 out of range',
            'Zz9-x1Yq',
        )]), CHROME);
        $other = $this->entries->fromPayload(browserReport([bundleError('Something else')]), CHROME);

        expect($first[0]['fingerprint'])->toBe($second[0]['fingerprint']);
        expect($other[0]['fingerprint'])->not->toBe($first[0]['fingerprint']);
    });

    it('drops an error with no frame in the theme dist', function (string $stack) {
        $entries = $this->entries->fromPayload(browserReport([[
            'type' => 'error',
            'name' => 'Error',
            'message' => 'x',
            'stack' => $stack,
        ]]), CHROME);

        expect($entries)->toBe([]);
    })->with([
        'console' => ["Error: x\n    at <anonymous>:1:7"],
        'extension' => ["Error: x\n    at chrome-extension://abcdef/content.js:10:3"],
        'other host' => ["Error: x\n    at https://cdn.test/wp-content/themes/theme/dist/app.js:1:1"],
        'no stack' => [''],
    ]);

    it('keeps a failed resource of the site host only, without its query', function () {
        $entries = $this->entries->fromPayload(browserReport([
            ['type' => 'resource', 'name' => 'img', 'message' => 'Failed', 'source' => 'https://site.test/a.jpg?w=10'],
            ['type' => 'resource', 'name' => 'fetch', 'message' => 'HTTP 404', 'source' => 'https://other.test/api'],
        ]), CHROME);

        expect($entries)->toHaveCount(1);
        expect($entries[0])->toMatchArray([
            'level' => 'resource',
            'class' => 'img',
            'message' => 'Failed https://site.test/a.jpg',
            'source' => 'https://site.test/a.jpg',
        ]);
    });

    it('keeps the origin of what a CSP violation blocked', function () {
        $entries = $this->entries->fromPayload(browserReport([
            ['type' => 'csp', 'name' => 'script-src-elem', 'message' => 'https://cdn.test/x.js?token=1'],
            ['type' => 'csp', 'name' => 'script-src', 'message' => 'inline'],
        ]), CHROME);

        expect(array_column($entries, 'message'))->toBe(['Blocked https://cdn.test', 'Blocked inline']);
    });

    it('keeps a page and a resource on any host of the site', function () {
        $entries = $this->entries->fromPayload(browserReport([
            ['type' => 'resource', 'name' => 'img', 'message' => 'Failed', 'source' => 'https://SITE.FR/a.jpg'],
        ], 'https://site.fr/a-propos/'), CHROME);

        expect($entries)->toHaveCount(1);
        expect($entries[0]['url'])->toBe('https://site.fr/a-propos/');
        expect($entries[0]['source'])->toBe('https://site.fr/a.jpg');
    });

    it('drops a report of a page on another host, and an unknown type', function () {
        expect($this->entries->fromPayload(browserReport([bundleError()], 'https://evil.test/'), CHROME))->toBe([]);
        expect($this->entries->fromPayload(browserReport([['type' => 'console']]), CHROME))->toBe([]);
        expect($this->entries->fromPayload(['entries' => 'x'], CHROME))->toBe([]);
    });

    it('reads at most 20 entries of a report', function () {
        $entries = $this->entries->fromPayload(browserReport(array_fill(0, 30, bundleError())), CHROME);

        expect($entries)->toHaveCount(BrowserEntries::MAX_ENTRIES);
    });

    it('names the browser and its major version', function (string $agent, string $name) {
        expect(BrowserEntries::browser($agent))->toBe($name);
    })->with([
        'chrome' => [CHROME, 'Chrome 131'],
        'edge' => ['Mozilla/5.0 Chrome/131.0 Safari/537.36 Edg/131.0.1', 'Edge 131'],
        'firefox' => ['Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0', 'Firefox 133'],
        'safari' => [
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Safari/605.1.15',
            'Safari 18',
        ],
        'other' => ['curl/8.0', 'Other'],
    ]);
});
