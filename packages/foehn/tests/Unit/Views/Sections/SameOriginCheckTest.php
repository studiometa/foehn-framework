<?php

declare(strict_types=1);

use Studiometa\Foehn\Views\Sections\SameOriginCheck;

describe('SameOriginCheck', function () {
    it('allows a request from the same origin', function (array $server) {
        expect(new SameOriginCheck()->refusal($server))->toBeNull();
    })->with([
        'Sec-Fetch-Site: same-origin' => [['HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_HOST' => 'example.com']],
        'Sec-Fetch-Site: none, typed or bookmarked' => [['HTTP_SEC_FETCH_SITE' => 'none']],
        'Sec-Fetch-Site in another case' => [['HTTP_SEC_FETCH_SITE' => 'Same-Origin']],
        'an Origin on the Host' => [['HTTP_ORIGIN' => 'https://example.com', 'HTTP_HOST' => 'example.com']],
        'an Origin on the Host, with a port' => [[
            'HTTP_ORIGIN' => 'http://localhost:8080',
            'HTTP_HOST' => 'localhost:8080',
        ]],
        'an Origin in another case' => [['HTTP_ORIGIN' => 'https://Example.COM', 'HTTP_HOST' => 'EXAMPLE.com']],
        'an IPv6 Origin' => [['HTTP_ORIGIN' => 'http://[::1]:8080', 'HTTP_HOST' => '[::1]:8080']],
        // One domain for each language: the Host of the request, not the home URL, is
        // what the Origin must match.
        'an Origin on a second domain of the site' => [[
            'HTTP_ORIGIN' => 'https://example.fr',
            'HTTP_HOST' => 'example.fr',
        ]],
        'neither header: not a browser' => [['HTTP_HOST' => 'example.com']],
    ]);

    it('refuses a request from another origin', function (array $server, string $reason) {
        expect(new SameOriginCheck()->refusal($server))->toBe($reason);
    })->with([
        'Sec-Fetch-Site: cross-site' => [
            ['HTTP_SEC_FETCH_SITE' => 'cross-site', 'HTTP_HOST' => 'example.com'],
            'Sec-Fetch-Site is "cross-site"',
        ],
        'Sec-Fetch-Site: same-site, a subdomain' => [
            ['HTTP_SEC_FETCH_SITE' => 'same-site', 'HTTP_HOST' => 'example.com'],
            'Sec-Fetch-Site is "same-site"',
        ],
        'an Origin on another host' => [
            ['HTTP_ORIGIN' => 'https://attacker.example', 'HTTP_HOST' => 'example.com'],
            'Origin "https://attacker.example" does not match Host "example.com"',
        ],
        'an Origin on another port' => [
            ['HTTP_ORIGIN' => 'https://example.com:8443', 'HTTP_HOST' => 'example.com'],
            'Origin "https://example.com:8443" does not match Host "example.com"',
        ],
        'an Origin with no Host' => [
            ['HTTP_ORIGIN' => 'https://example.com'],
            'Origin "https://example.com" does not match Host ""',
        ],
        'Origin: null, from a sandboxed frame' => [
            ['HTTP_ORIGIN' => 'null', 'HTTP_HOST' => 'example.com'],
            'Origin "null" has no host',
        ],
    ]);

    it('reads Sec-Fetch-Site first, and ignores Origin when it is present', function () {
        $check = new SameOriginCheck();

        expect($check->refusal([
            'HTTP_SEC_FETCH_SITE' => 'cross-site',
            'HTTP_ORIGIN' => 'https://example.com',
            'HTTP_HOST' => 'example.com',
        ]))
            ->toBe('Sec-Fetch-Site is "cross-site"');

        expect($check->refusal([
            'HTTP_SEC_FETCH_SITE' => 'same-origin',
            'HTTP_ORIGIN' => 'https://attacker.example',
            'HTTP_HOST' => 'example.com',
        ]))->toBeNull();
    });
});
