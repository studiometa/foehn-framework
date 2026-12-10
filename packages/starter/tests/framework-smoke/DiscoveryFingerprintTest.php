<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Site;

/**
 * The fingerprint of the discovery cache, against a real WordPress.
 *
 * The unit suite proves that the runner clears a cache with another fingerprint. What
 * only a real site can show is that a class a deploy adds registers on the first
 * request of the new release, with the cache of the earlier release still on disk. The
 * release is `service.version` in `OTEL_RESOURCE_ATTRIBUTES`, set for one command.
 */

/** A class the suite writes and removes: one filter, so WordPress can tell it registered. */
const FINGERPRINT_FIXTURE = 'theme/app/Hooks/SmokeFingerprintHooks.php';

function removeFingerprintFixture(): void
{
    if (is_file(Site::path(FINGERPRINT_FIXTURE))) {
        unlink(Site::path(FINGERPRINT_FIXTURE));
    }
}

/**
 * Whether the filter of the fixture is registered, in a WP-CLI process with $environment.
 */
function fingerprintFilterRegistered(string $environment = ''): ?string
{
    return Site::wp(trim($environment
    . ' wp eval "echo has_filter(\'foehn/smoke/fingerprint\') === false ? \'no\' : \'yes\';"'));
}

beforeEach(function () {
    Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.');
});

afterAll(function () {
    if (!Site::isRunning()) {
        return;
    }

    removeFingerprintFixture();
    Site::wp('wp foehn discovery:clear');
});

it('registers a class that a release adds, with the cache of the earlier release on disk', function () {
    removeFingerprintFixture();
    Site::wp('wp foehn discovery:clear');

    // The earlier release writes its cache.
    expect(fingerprintFilterRegistered())->toBe('no');

    file_put_contents(Site::path(FINGERPRINT_FIXTURE), <<<'PHP'
        <?php

        declare(strict_types=1);

        namespace App\Hooks;

        use Studiometa\Foehn\Attributes\AsFilter;

        // Written by the smoke suite, removed when it finishes.
        final class SmokeFingerprintHooks
        {
            #[AsFilter('foehn/smoke/fingerprint')]
            public function fingerprint(string $value): string
            {
                return $value;
            }
        }
        PHP);

    // Same release: the cache does not name the new class, so it is not registered.
    expect(fingerprintFilterRegistered())->toBe('no');

    // A new release: the fingerprint changed, so discovery scans again.
    expect(fingerprintFilterRegistered('OTEL_RESOURCE_ATTRIBUTES=service.version=smoke-next'))->toBe('yes');
    expect(Site::run('OTEL_RESOURCE_ATTRIBUTES=service.version=smoke-next wp foehn discovery:status')['output'])
        ->toContain('Cache written for: this fingerprint');
});
