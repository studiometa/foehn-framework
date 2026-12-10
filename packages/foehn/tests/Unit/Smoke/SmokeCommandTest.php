<?php

declare(strict_types=1);

use Studiometa\Foehn\Console\WpCli;
use Studiometa\Foehn\Discovery\DiscoveryLocations;
use Studiometa\Foehn\Errors\ErrorLog;
use Studiometa\Foehn\Smoke\KnownErrors;
use Studiometa\Foehn\Smoke\SmokeCommand;
use Studiometa\Foehn\Trace\SignedRequest;

/**
 * The messages the command gave through one WP-CLI method.
 *
 * @return list<string>
 */
function smokeCommandOutput(string $method): array
{
    return array_column(array_column(wp_stub_get_calls($method), 'args'), 'message');
}

describe('SmokeCommand', function () {
    beforeEach(function () {
        wp_stub_reset();
        $GLOBALS['wp_stub_home_url'] = 'https://acme.test';
        $GLOBALS['wp_stub_remote_headers'] = ['X-Foehn-Request-Id' => 'a1b2c3'];
        $this->directory = errorLogDirectory();
        $this->log = new ErrorLog($this->directory);
        $this->root = sys_get_temp_dir() . '/foehn-smoke-' . bin2hex(random_bytes(4));
        $this->signer = new SignedRequest('a-test-key');
        $this->command = fn(?string $root = null): SmokeCommand => new SmokeCommand(
            new WpCli(),
            $this->log,
            testDiscoveryRunner(bootTestContainer(), testFixturePath('InspectApp')),
            new DiscoveryLocations($root),
        );
    });

    afterEach(function () {
        tearDownTestContainer();
        removeErrorLogDirectory($this->directory);
        unset($GLOBALS['wp_stub_remote_headers'], $GLOBALS['wp_stub_remote_status'], $GLOBALS['wp_stub_home_url']);

        if (is_dir($this->root)) {
            exec('rm -rf ' . escapeshellarg($this->root));
        }
    });

    it('refuses a --fail-on level it does not know, and requests nothing', function () {
        ($this->command)()->smoke(['fail-on' => 'loud'], $this->signer);

        expect(smokeCommandOutput('wp_cli_error'))->toBe([
            '--fail-on must be one of: deprecated, notice, warning, exception, fatal.',
        ]);
        expect(wp_stub_get_calls('wp_remote_get'))->toBe([]);
    });

    it('refuses a --url that is not a URL', function (mixed $url) {
        ($this->command)()->smoke(['url' => $url], $this->signer);

        expect(smokeCommandOutput('wp_cli_error'))->toBe(['--url must be a URL such as http://localhost:8080.']);
        expect(wp_stub_get_calls('wp_remote_get'))->toBe([]);
    })->with([
        'no scheme' => ['localhost:8080'],
        'another scheme' => ['ftp://localhost'],
        'not a string' => [true],
    ]);

    it('prints the URLs at the --url base and the skipped routes with --dry-run, and requests nothing', function () {
        ($this->command)()->smoke(['dry-run' => true, 'url' => 'http://localhost:8080'], $this->signer);

        $lines = smokeCommandOutput('wp_cli_log');

        expect($lines[0])->toBe('http://localhost:8080/  (home)');
        expect($lines)->toContain(
            'http://localhost:8080/webhook/stripe/  (rewrite rule ^webhook/stripe/?$)',
            'http://localhost:8080/wp-json/shop/v1/products  (REST route /shop/v1/products)',
            'skip rewrite rule ^_image/(.+)$: the rule has a parameter',
            'skip REST route /shop/v1/products: the route does not answer GET',
        );
        expect(wp_stub_get_calls('wp_remote_get'))->toBe([]);
        expect(wp_stub_get_calls('wp_cli_error'))->toBe([]);
        expect(wp_stub_get_calls('wp_cli_success'))->toBe([]);
    });

    it('stops when the known errors file of the project is not valid', function () {
        mkdir($this->root . '/vendor/composer', 0o777, true);
        file_put_contents($this->root . '/composer.json', '{}');
        file_put_contents($this->root . '/vendor/composer/installed.json', '{}');
        file_put_contents($this->root . '/' . KnownErrors::FILE, '{"fingerprint": "3fa2c1b4"}');

        ($this->command)($this->root)->smoke([], $this->signer);

        expect(smokeCommandOutput('wp_cli_error'))->toBe([
            'smoke-known-errors.json must be a JSON list of {"fingerprint": "…", "reason": "…"} objects.',
        ]);
        expect(wp_stub_get_calls('wp_remote_get'))->toBe([]);
    });

    it('stops when the salts that sign the requests are not set', function () {
        expect(defined('AUTH_KEY') && defined('AUTH_SALT'))->toBeFalse();

        ($this->command)()([], []);

        expect(smokeCommandOutput('wp_cli_error'))->toBe([
            'The AUTH_KEY and AUTH_SALT constants are not set: the command cannot sign its requests.',
        ]);
        expect(wp_stub_get_calls('wp_remote_get'))->toBe([]);
    });

    it('prints one line per URL and succeeds when no request recorded an error', function () {
        ($this->command)()->smoke([], $this->signer);

        $requested = count(wp_stub_get_calls('wp_remote_get'));
        $lines = smokeCommandOutput('wp_cli_log');

        expect($requested)->toBeGreaterThan(0);
        expect($lines[0])->toMatch('#^ok   200 +\d+ ms  https://acme\.test/$#');
        expect(end($lines))
            ->toStartWith('Every field of an error: wp foehn errors --request=<id> --format=json. Ids: a1b2c3');
        // An empty line before the hint on the ids.
        expect(smokeCommandOutput('wp_cli_line'))->toBe(['']);
        expect(wp_stub_get_calls('wp_cli_error'))->toBe([]);
        expect(smokeCommandOutput('wp_cli_success'))->toBe([sprintf(
            '%d URLs, no error at or above warning.',
            $requested,
        )]);
    });

    it('fails with the number of URLs that failed', function () {
        $GLOBALS['wp_stub_remote_status'] = 500;

        ($this->command)()->smoke([], $this->signer);

        $requested = count(wp_stub_get_calls('wp_remote_get'));

        expect(smokeCommandOutput('wp_cli_log')[0])->toMatch('#^FAIL 500 +\d+ ms  https://acme\.test/$#');
        expect(smokeCommandOutput('wp_cli_error'))->toBe([sprintf('%d of %d URLs failed.', $requested, $requested)]);
        expect(wp_stub_get_calls('wp_cli_success'))->toBe([]);
    });

    it('fails on a recorded error at --fail-on, and passes on it below', function () {
        $this->log->append([
            'level' => 'notice',
            'exception.type' => 'E_NOTICE',
            'exception.message' => 'Undefined index: price',
            'fingerprint' => '3fa2c1b4',
            'http.request.id' => 'a1b2c3',
        ]);

        ($this->command)()->smoke([], $this->signer);

        expect(wp_stub_get_calls('wp_cli_error'))->toBe([]);
        expect(smokeCommandOutput('wp_cli_log'))
            ->toContain('     notice E_NOTICE: Undefined index: price · fingerprint 3fa2c1b4');

        wp_stub_reset();
        ($this->command)()->smoke(['fail-on' => 'notice'], $this->signer);

        expect(smokeCommandOutput('wp_cli_error')[0] ?? '')->toEndWith('URLs failed.');
    });

    it('reads the known errors of the project, and reports the ones that matched nothing', function () {
        mkdir($this->root . '/vendor/composer', 0o777, true);
        file_put_contents($this->root . '/composer.json', '{}');
        file_put_contents($this->root . '/vendor/composer/installed.json', '{}');
        file_put_contents(
            $this->root . '/' . KnownErrors::FILE,
            '[{"fingerprint": "3fa2c1b4", "reason": "A plugin warns."}, {"fingerprint": "00aa11bb", "reason": "Gone."}]',
        );
        $this->log->append([
            'level' => 'warning',
            'exception.type' => 'E_WARNING',
            'exception.message' => 'Undefined variable $price',
            'fingerprint' => '3fa2c1b4',
            'file' => 'theme/app/Controllers/ProductController.php',
            'line' => 24,
            'http.request.id' => 'a1b2c3',
        ]);

        ($this->command)($this->root)->smoke([], $this->signer);

        expect(smokeCommandOutput('wp_cli_log'))
            ->toContain(
                '     warning E_WARNING: Undefined variable $price · theme/app/Controllers/ProductController.php:24 · fingerprint 3fa2c1b4 · known: A plugin warns.',
                'The known error 00aa11bb (Gone.) matched no error. Remove it from smoke-known-errors.json.',
            );
        expect(wp_stub_get_calls('wp_cli_error'))->toBe([]);
        expect(wp_stub_get_calls('wp_cli_success'))->toHaveCount(1);
    });

    it('writes a JSON report with --output, in a folder it creates', function () {
        $path = $this->root . '/reports/smoke.json';

        ($this->command)()->smoke(['output' => $path, 'fail-on' => 'notice'], $this->signer);

        expect($path)->toBeFile();

        $report = json_decode((string) file_get_contents($path), true);

        expect($report)->toHaveKeys(['failOn', 'urls', 'unusedKnownErrors', 'failed', 'skipped']);
        expect($report['failOn'])->toBe('notice');
        expect($report['failed'])->toBeFalse();
        expect($report['urls'][0])->toMatchArray(['url' => 'https://acme.test/', 'source' => 'home', 'status' => 200]);
        expect($report['skipped'])->toContain([
            'source' => 'rewrite rule ^_image/(.+)$',
            'reason' => 'the rule has a parameter',
        ]);
        expect(smokeCommandOutput('wp_cli_log'))->toContain('Report: ' . $path);
    });

    it('writes no report with an empty --output', function () {
        ($this->command)()->smoke(['output' => ''], $this->signer);

        expect(array_filter(smokeCommandOutput('wp_cli_log'), static fn(string $line): bool => str_starts_with(
            $line,
            'Report: ',
        )))->toBe([]);
        expect(wp_stub_get_calls('wp_cli_warning'))->toBe([]);
    });

    it('warns when it cannot write the report, and still gives the result', function () {
        mkdir($this->root, 0o777, true);
        // A file where the folder of the report should be.
        file_put_contents($this->root . '/reports', '');
        $path = $this->root . '/reports/smoke.json';
        set_error_handler(static fn(): bool => true);

        try {
            ($this->command)()->smoke(['output' => $path], $this->signer);
        } finally {
            restore_error_handler();
        }

        expect(smokeCommandOutput('wp_cli_warning'))->toBe(['Could not write the report to ' . $path . '.']);
        expect(wp_stub_get_calls('wp_cli_success'))->toHaveCount(1);
    });
});

describe('SmokeCommand::lines', function () {
    it('gives the status, the problem, the errors and the ids of each URL', function () {
        $url = static fn(array $fields): array => [
            'url' => 'https://acme.test/',
            'source' => 'home',
            'status' => 200,
            'timeMs' => 12,
            'requestId' => null,
            'problem' => null,
            'errors' => [],
            'failed' => false,
            ...$fields,
        ];
        $report = [
            'urls' => [
                $url([
                    'url' => 'https://acme.test/down/',
                    'status' => null,
                    'problem' => 'the request failed: timeout',
                    'failed' => true,
                ]),
                $url([
                    'url' => 'https://acme.test/shop/',
                    'requestId' => 'a1b2c3',
                    'failed' => true,
                    'errors' => [
                        ['level' => 'warning', 'type' => 'E_WARNING', 'message' => 'One', 'fingerprint' => 'aaaaaaaa'],
                        [
                            'level' => 'fatal',
                            'type' => 'Error',
                            'message' => 'Two',
                            'file' => 'theme/app/Shop.php',
                            'fingerprint' => 'bbbbbbbb',
                        ],
                    ],
                ]),
                $url(['url' => 'https://acme.test/about/', 'requestId' => 'd4e5f6']),
            ],
            'unusedKnownErrors' => [],
            'failed' => true,
        ];

        expect(SmokeCommand::lines($report, [], KnownErrors::none()))->toBe([
            'FAIL ---    12 ms  https://acme.test/down/',
            '     the request failed: timeout',
            'FAIL 200    12 ms  https://acme.test/shop/  2 errors',
            '     warning E_WARNING: One · fingerprint aaaaaaaa',
            '     fatal Error: Two · theme/app/Shop.php:0 · fingerprint bbbbbbbb',
            'ok   200    12 ms  https://acme.test/about/',
            '',
            'Every field of an error: wp foehn errors --request=<id> --format=json. Ids: a1b2c3, d4e5f6',
        ]);
    });

    it('gives no hint on the ids when no response had one', function () {
        $report = [
            'urls' => [[
                'url' => 'https://acme.test/',
                'source' => 'home',
                'status' => 503,
                'timeMs' => 3,
                'requestId' => null,
                'problem' => null,
                'errors' => [],
                'failed' => true,
            ]],
            'unusedKnownErrors' => [],
            'failed' => true,
        ];

        expect(SmokeCommand::lines(
            $report,
            [['source' => 'REST route /acme/v1/items', 'reason' => 'the route does not answer GET']],
            KnownErrors::none(),
        ))->toBe([
            'FAIL 503     3 ms  https://acme.test/',
            'skip REST route /acme/v1/items: the route does not answer GET',
        ]);
    });
});
