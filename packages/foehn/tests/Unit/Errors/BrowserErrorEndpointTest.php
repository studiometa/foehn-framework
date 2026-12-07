<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\FoehnConfig;
use Studiometa\Foehn\Errors\BrowserErrorEndpoint;
use Studiometa\Foehn\Errors\BrowserErrorStore;

/**
 * A report posted to the endpoint, as `sendBeacon()` sends it.
 */
function browserErrorRequest(string $body, ?string $origin = 'https://site.test'): WP_REST_Request
{
    $request = new WP_REST_Request('POST', '/foehn/v1/browser-errors');
    $request->set_body($body);
    $request->set_header('content-type', 'text/plain;charset=UTF-8');
    $request->set_header('user-agent', 'Mozilla/5.0 Firefox/133.0');

    if ($origin !== null) {
        $request->set_header('origin', $origin);
    }

    return $request;
}

/**
 * A report with one error of the theme's bundle.
 */
function browserErrorBody(): string
{
    return (string) json_encode([
        'url' => 'https://site.test/about/',
        'build' => 'abc12345',
        'entries' => [[
            'type' => 'error',
            'name' => 'TypeError',
            'message' => 'x is undefined',
            'stack' => "TypeError: x is undefined\n    at https://site.test/wp-content/themes/theme/dist/assets/app.js:1:20",
            'count' => 1,
        ]],
    ]);
}

describe('BrowserErrorEndpoint', function () {
    beforeEach(function () {
        wp_stub_reset();
        $GLOBALS['wp_stub_home_url'] = 'https://site.test';
        $GLOBALS['wp_stub_template_directory_uri'] = 'https://site.test/wp-content/themes/theme';
        $this->directory = errorLogDirectory();
        $this->store = new BrowserErrorStore($this->directory);
        $this->endpoint = new BrowserErrorEndpoint($this->store, new FoehnConfig(recordBrowserErrors: true));
    });

    afterEach(function () {
        removeErrorLogDirectory($this->directory);
        wp_stub_reset();
    });

    it('stores an error of the theme bundle and answers 204', function () {
        $response = $this->endpoint->receive(browserErrorRequest(browserErrorBody()));

        expect($response->get_status())->toBe(204);
        expect($this->store->issues())->toHaveCount(1);
        expect($this->store->issues()[0]['builds'])->toBe(['abc12345']);
        expect($this->store->issues()[0]['browsers'])->toBe(['Firefox 133' => 1]);
        expect($this->store->samples()->entries()[0]['build'])->toBe('abc12345');
    });

    it('answers 204 and stores nothing when no entry is kept', function () {
        $body = (string) json_encode([
            'url' => 'https://site.test/',
            'entries' => [[
                'type' => 'error',
                'message' => 'typed in the console',
                'stack' => "Error\n    at <anonymous>:1:7",
            ]],
        ]);

        expect($this->endpoint->receive(browserErrorRequest($body))->get_status())->toBe(204);
        expect($this->store->issues())->toBe([]);
    });

    it('refuses a body larger than 16 KB', function () {
        $response = $this->endpoint->receive(browserErrorRequest(str_repeat('a', BrowserErrorEndpoint::MAX_BODY + 1)));

        expect($response->get_status())->toBe(413);
        expect($this->store->issues())->toBe([]);
    });

    it('refuses a foreign or missing Origin', function (?string $origin) {
        $response = $this->endpoint->receive(browserErrorRequest(browserErrorBody(), $origin));

        expect($response->get_status())->toBe(403);
        expect($this->store->issues())->toBe([]);
    })->with(['foreign' => ['https://evil.test'], 'missing' => [null], 'null' => ['null']]);

    it('refuses a body that is not JSON', function () {
        expect($this->endpoint->receive(browserErrorRequest('not json'))->get_status())->toBe(400);
    });

    it('is registered only when browser errors are recorded', function () {
        expect($this->endpoint->isEnabled())->toBeTrue();
        expect(
            new BrowserErrorEndpoint($this->store, new FoehnConfig(recordBrowserErrors: false))->isEnabled(),
        )->toBeFalse();
    });
});
