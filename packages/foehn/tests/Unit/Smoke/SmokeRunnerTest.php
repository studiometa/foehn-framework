<?php

declare(strict_types=1);

use Studiometa\Foehn\Errors\ErrorLog;
use Studiometa\Foehn\Smoke\FailOn;
use Studiometa\Foehn\Smoke\KnownErrors;
use Studiometa\Foehn\Smoke\SmokeCommand;
use Studiometa\Foehn\Smoke\SmokeRunner;
use Studiometa\Foehn\Smoke\SmokeSources;
use Studiometa\Foehn\Smoke\SmokeTargets;
use Studiometa\Foehn\Trace\SignedRequest;

/**
 * An entry of the error log, as the recorder writes it.
 *
 * @param array<string, mixed> $fields
 * @return array<string, mixed>
 */
function smokeEntry(array $fields = []): array
{
    return [
        'time' => '2026-12-09T10:00:00Z',
        'level' => 'warning',
        'exception.type' => 'E_WARNING',
        'exception.message' => 'Undefined variable $price',
        'fingerprint' => '3fa2c1b4',
        'file' => 'theme/app/Controllers/ProductController.php',
        'line' => 24,
        'http.request.id' => 'a1b2c3',
        ...$fields,
    ];
}

function smokeRunner(
    ErrorLog $log,
    string $failOn = 'warning',
    ?KnownErrors $known = null,
    ?string $base = null,
): SmokeRunner {
    return new SmokeRunner(
        $log,
        new SignedRequest('a-test-key'),
        FailOn::fromLevel($failOn) ?? throw new LogicException('level'),
        $known ?? KnownErrors::none(),
        $base,
        settle: 0,
    );
}

describe('SmokeRunner', function () {
    beforeEach(function () {
        wp_stub_reset();
        $this->directory = errorLogDirectory();
        $this->log = new ErrorLog($this->directory);
        $this->targets = SmokeTargets::from(new SmokeSources(home: 'https://acme.test/'));
        $GLOBALS['wp_stub_remote_headers'] = ['X-Foehn-Request-Id' => 'a1b2c3'];
    });

    afterEach(function () {
        removeErrorLogDirectory($this->directory);
        unset($GLOBALS['wp_stub_remote_headers'], $GLOBALS['wp_stub_remote_status'], $GLOBALS['wp_stub_remote_error']);
    });

    it('signs each request, and passes when the request recorded nothing', function () {
        $this->log->append(smokeEntry(['http.request.id' => 'ffffff']));

        $report = smokeRunner($this->log)->run($this->targets);
        $call = wp_stub_get_calls('wp_remote_get')[0]['args'];

        expect($call['url'])->toBe('https://acme.test/');
        expect(new SignedRequest('a-test-key')->verify(
            $call['args']['headers']['X-Foehn-Smoke'],
            'GET',
            '/',
        ))->toBeTrue();
        expect($report['failed'])->toBeFalse();
        expect($report['urls'][0])->toMatchArray([
            'url' => 'https://acme.test/',
            'source' => 'home',
            'status' => 200,
            'requestId' => 'a1b2c3',
            'problem' => null,
            'errors' => [],
            'failed' => false,
        ]);
    });

    it('fails on a warning the request recorded, and gives the error', function () {
        $this->log->append(smokeEntry());

        $report = smokeRunner($this->log)->run($this->targets);

        expect($report['failed'])->toBeTrue();
        expect($report['urls'][0]['errors'])->toBe([[
            'level' => 'warning',
            'type' => 'E_WARNING',
            'message' => 'Undefined variable $price',
            'file' => 'theme/app/Controllers/ProductController.php',
            'line' => 24,
            'fingerprint' => '3fa2c1b4',
            'known' => null,
            'fails' => true,
        ]]);
    });

    it('reports a notice without a failure, and fails on it with --fail-on=notice', function () {
        $this->log->append(smokeEntry(['level' => 'notice', 'exception.type' => 'E_NOTICE']));

        expect(smokeRunner($this->log)->run($this->targets)['failed'])->toBeFalse();
        expect(smokeRunner($this->log, 'notice')->run($this->targets)['failed'])->toBeTrue();
    });

    it('fails only on exceptions and fatal errors with --fail-on=exception', function () {
        $this->log->append(smokeEntry());

        expect(smokeRunner($this->log, 'exception')->run($this->targets)['failed'])->toBeFalse();
    });

    it('reports a known error without a failure, and the known errors that matched nothing', function () {
        $this->log->append(smokeEntry());
        $known = KnownErrors::fromJson(
            '[{"fingerprint": "3fa2c1b4", "reason": "A plugin warns."}, {"fingerprint": "00aa11bb", "reason": "Gone."}]',
        );

        $report = smokeRunner($this->log, known: $known instanceof KnownErrors ? $known : null)->run($this->targets);

        expect($report['failed'])->toBeFalse();
        expect($report['urls'][0]['errors'][0]['known'])->toBe('A plugin warns.');
        expect($report['unusedKnownErrors'])->toBe(['00aa11bb']);
    });

    it('fails on a status of 500 or more, even with no recorded error', function () {
        $GLOBALS['wp_stub_remote_status'] = 503;

        $report = smokeRunner($this->log)->run($this->targets);

        expect($report['failed'])->toBeTrue();
        expect($report['urls'][0]['status'])->toBe(503);
    });

    it('fails when the response has no request id, because its errors cannot be read', function () {
        $GLOBALS['wp_stub_remote_headers'] = [];

        $report = smokeRunner($this->log)->run($this->targets);

        expect($report['failed'])->toBeTrue();
        expect($report['urls'][0]['problem'])
            ->toBe('no X-Foehn-Request-Id header: the site did not run the request, or did not accept the signature');
    });

    it('fails when the request fails', function () {
        $GLOBALS['wp_stub_remote_error'] = true;

        $report = smokeRunner($this->log)->run($this->targets);

        expect($report['failed'])->toBeTrue();
        expect($report['urls'][0]['problem'])->toBe('the request failed: stubbed failure');
    });

    it('requests the site at the base that --url gives', function () {
        smokeRunner(
            $this->log,
            base: 'http://localhost:8080',
        )->run(SmokeTargets::from(new SmokeSources(home: 'https://acme.test/', posts: [
            'post' => 'https://acme.test/hello/?lang=fr',
        ])));

        expect(array_column(array_column(wp_stub_get_calls('wp_remote_get'), 'args'), 'url'))->toBe([
            'http://localhost:8080/',
            'http://localhost:8080/hello/?lang=fr',
        ]);
    });

    it('prints one line per URL, its errors, and the skipped routes', function () {
        $this->log->append(smokeEntry());
        $targets = SmokeTargets::from(new SmokeSources(home: 'https://acme.test/', rewriteRules: ['^items/(\d+)/?$']));

        $report = smokeRunner($this->log)->run($targets);
        $lines = SmokeCommand::lines($report, $targets->skipped, KnownErrors::none());

        expect($lines[0])->toMatch('#^FAIL 200 +\d+ ms  https://acme\.test/  1 error$#');
        expect($lines[1])
            ->toBe(
                '     warning E_WARNING: Undefined variable $price · theme/app/Controllers/ProductController.php:24 · fingerprint 3fa2c1b4',
            );
        expect($lines[2])->toBe('skip rewrite rule ^items/(\d+)/?$: the rule has a parameter');
        expect(end($lines))->toBe('Every field of an error: wp foehn errors --request=<id> --format=json. Ids: a1b2c3');
    });
});
