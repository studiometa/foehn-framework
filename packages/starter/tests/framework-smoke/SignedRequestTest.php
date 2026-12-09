<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Client;
use Studiometa\Foehn\Smoke\Support\Site;

/**
 * The signed `X-Foehn-Smoke` header and the error log outside the web root, against a
 * real WordPress.
 *
 * The site is made to behave as in production by default: config files of the `local`
 * environment turn error recording and request tracing off. Then a page that throws is
 * requested three times: without the header, with a wrong signature and with a valid
 * signature. Only the signed request is traced, sends its id, and writes its error to the
 * log, as one JSON line with the OpenTelemetry field names.
 *
 * The signature is made in the container, with the keys of the site: the test process
 * does not have them.
 */

/** The fixtures this file copies into the site, by their path in the starter. */
const SIGNED_FIXTURES = [
    'theme/app/errors.local.config.php' => 'errors-off-config.php',
    'theme/app/trace.local.config.php' => 'trace-off-config.php',
    'web/wp-content/mu-plugins/smoke-signed-request-error.php' => 'signed-request-error.php',
];

const SIGNED_PATH = '/foehn-smoke-signed-error/';

/**
 * The entries `wp foehn errors` printed as JSON, the last line that decodes to a list.
 *
 * @return list<array<string, mixed>>
 */
function signedErrors(string $options = ''): array
{
    $lines = explode("\n", Site::run('wp foehn errors --format=json --limit=20 ' . $options)['output']);

    foreach (array_reverse($lines) as $line) {
        $entries = json_decode(trim($line), true);

        if (is_array($entries) && array_is_list($entries)) {
            return $entries;
        }
    }

    return [];
}

/**
 * A valid `X-Foehn-Smoke` value for a GET of a path, signed in the container.
 */
function signedHeader(string $path): string
{
    $code = sprintf('echo Studiometa\Foehn\Trace\SignedRequest::fromSalts()?->header("GET", %s) ?? "";', var_export(
        $path,
        true,
    ));

    return (string) Site::wp('wp eval ' . escapeshellarg($code));
}

function signedCleanUp(): void
{
    foreach (array_keys(SIGNED_FIXTURES) as $fixture) {
        if (is_file(Site::path($fixture))) {
            unlink(Site::path($fixture));
        }
    }
}

beforeAll(function () {
    if (!Site::isRunning()) {
        return;
    }

    signedCleanUp();

    foreach (SIGNED_FIXTURES as $target => $fixture) {
        copy(__DIR__ . '/fixtures/' . $fixture, Site::path($target));
    }

    Site::wp('wp foehn discovery:clear');
});

afterAll(function () {
    if (!Site::isRunning()) {
        return;
    }

    signedCleanUp();
    Site::wp('wp foehn discovery:clear');
    Site::run('wp foehn errors --clear');
});

beforeEach(function () {
    Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.');

    Site::run('wp foehn errors --clear');
});

it('records nothing and traces nothing for a request without the header', function () {
    $response = Client::get((string) Site::url() . SIGNED_PATH);

    expect($response->status)->toBe(500);
    expect($response->header('X-Foehn-Request-Id'))->toBeNull();
    expect($response->header('X-Foehn-Trace'))->toBeNull();
    expect(signedErrors())->toBe([]);
});

it('treats a request with a wrong signature as a normal request', function () {
    $response = Client::get((string) Site::url() . SIGNED_PATH, headers: [
        'X-Foehn-Smoke' => (time() + 30) . '.' . str_repeat('0', 64),
    ]);

    expect($response->status)->toBe(500);
    expect($response->header('X-Foehn-Request-Id'))->toBeNull();
    expect(signedErrors())->toBe([]);
});

it('traces a signed request and writes its error to the log outside the web root', function () {
    $header = signedHeader(SIGNED_PATH);

    expect($header)->toMatch('/^\d+\.[0-9a-f]{64}$/');

    $response = Client::get((string) Site::url() . SIGNED_PATH, headers: ['X-Foehn-Smoke' => $header]);
    $id = $response->header('X-Foehn-Request-Id');

    expect($response->status)->toBe(500);
    expect($id)->toMatch('/^[0-9a-f]{6}$/');

    $entries = signedErrors('--request=' . $id);

    expect($entries)->toHaveCount(1);
    expect($entries[0]['exception.type'])->toBe(RuntimeException::class);
    expect($entries[0]['exception.message'])->toBe('Signed request smoke error');
    expect($entries[0]['exception.stacktrace'])->toBeString();
    expect($entries[0]['http.request.id'])->toBe($id);
    expect($entries[0]['deployment.environment.name'])->toBe('local');
    expect($entries[0]['fingerprint'])->toMatch('/^[0-9a-f]{8}$/');
    expect($entries[0])->toHaveKeys(['service.name', 'service.version', 'foehn.version']);

    // One JSON line in var/log/foehn, outside the web root.
    $file = Site::path('var/log/foehn/errors.jsonl');

    expect(is_file($file))->toBeTrue();
    expect((string) file_get_contents($file))->toContain('"http.request.id":"' . $id . '"');
    expect(
        is_dir(Site::path('web/wp-content/cache/foehn/errors'))
        && is_file(Site::path('web/wp-content/cache/foehn/errors/errors.jsonl')),
    )->toBeFalse();
});

it('refuses the signature of a request for another path', function () {
    $response = Client::get((string) Site::url() . SIGNED_PATH, headers: [
        'X-Foehn-Smoke' => signedHeader('/another-path/'),
    ]);

    expect($response->header('X-Foehn-Request-Id'))->toBeNull();
    expect(signedErrors())->toBe([]);
});
