<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\PageCacheConfig;
use Studiometa\Foehn\Config\PageCacheStorage;
use Studiometa\Foehn\Cron\Heartbeat;
use Studiometa\Foehn\PageCache\BucketStore;
use Studiometa\Foehn\PageCache\CacheKey;
use Studiometa\Foehn\PageCache\Store;
use Studiometa\Foehn\Security\Salts;
use Studiometa\Foehn\Verification\Production\CronCheck;
use Studiometa\Foehn\Verification\Production\DebugCheck;
use Studiometa\Foehn\Verification\Production\EnvironmentCheck;
use Studiometa\Foehn\Verification\Production\IndexingCheck;
use Studiometa\Foehn\Verification\Production\MigrationsCheck;
use Studiometa\Foehn\Verification\Production\PageCacheCheck;
use Studiometa\Foehn\Verification\Production\PageCacheSnippetCheck;
use Studiometa\Foehn\Verification\Production\PublicFilesCheck;
use Studiometa\Foehn\Verification\Production\ReportingCheck;
use Studiometa\Foehn\Verification\Production\SaltsCheck;
use Studiometa\Foehn\Verification\Production\TwigCacheCheck;
use Studiometa\Foehn\Verification\VerificationStatus;
use Tests\Fixtures\Integrations\OpenTelemetry\OpenTelemetry;
use Tests\Fixtures\Integrations\Sentry\Sentry;
use Tests\Fixtures\Reporters\RecordingReporter;

/**
 * The production profile's checks, one fixture per way a deployment can be unsafe.
 *
 * Every check takes its inputs through its constructor rather than reading a constant,
 * which is what makes this file possible: `WP_DEBUG`, `DISABLE_WP_CRON` and the eight
 * salts cannot be varied inside one PHP process, so a check that read them itself could
 * only be tested by spawning a subprocess per fixture. The reading lives in
 * `ProductionChecks`, and what is asserted here is the judgement.
 */

/**
 * The one result a single-result check returns.
 */
function onlyResult(object $check): \Studiometa\Foehn\Verification\VerificationResult
{
    $results = $check->run();

    expect($results)->toHaveCount(1);

    return $results[0];
}

/**
 * Eight distinct, plausible keys — the shape a generated production install has.
 *
 * @return array<string, string>
 */
function realSalts(): array
{
    $values = [];

    foreach (Salts::NAMES as $index => $name) {
        // 64 characters, like WordPress's own generator and `Salts::generate()`, and
        // different per name so the uniqueness rule has something to agree with.
        $values[$name] = str_pad('key' . $index, 64, 'abcdefgh' . $index);
    }

    return $values;
}

beforeEach(function () {
    wp_stub_reset();
    unset($GLOBALS['wp_stub_environment_type']);
});

describe('environment', function () {
    it('passes only when the site says production', function () {
        expect(onlyResult(new EnvironmentCheck('production'))->status)->toBe(VerificationStatus::Pass);
    });

    it('fails on every other environment, rather than adapting to it', function () {
        // The gate does not relax when the site says staging. If it did, a production
        // machine whose WP_ENVIRONMENT_TYPE was simply wrong would sail through — and
        // that is the misconfiguration most worth catching, because the page cache and
        // the indexing guard key off the same value.
        foreach (['staging', 'development', 'local', '', 'Production'] as $environment) {
            $result = onlyResult(new EnvironmentCheck($environment));

            expect($result->status)->toBe(VerificationStatus::Fail, "environment '{$environment}'");
            expect($result->details['resolved'])->toBe($environment);
        }
    });
});

describe('debug', function () {
    it('passes when both constants are off', function () {
        expect(onlyResult(new DebugCheck(false, false))->status)->toBe(VerificationStatus::Pass);
    });

    it('fails on debug, on debug display, and on both', function () {
        foreach ([
            [true,  false, 'WP_DEBUG'],
            [false, true,  'WP_DEBUG_DISPLAY'],
            [true,  true,  'and'],
        ] as $case) {
            [$debug, $display, $expected] = $case;
            $result = onlyResult(new DebugCheck($debug, $display));

            expect($result->status)->toBe(VerificationStatus::Fail);
            expect($result->summary)->toContain($expected);
        }
    });
});

describe('indexing', function () {
    it('passes when WordPress allows indexing and the guard is inactive', function () {
        expect(onlyResult(new IndexingCheck(true, false))->status)->toBe(VerificationStatus::Pass);
    });

    it('fails when WordPress is discouraging search engines', function () {
        // How a production site gets de-indexed by a row nobody remembers writing:
        // staging databases get copied to production and blog_public travels with them.
        $result = onlyResult(new IndexingCheck(false, false));

        expect($result->status)->toBe(VerificationStatus::Fail);
        expect($result->summary)->toContain('blog_public');
    });

    it('fails when the non-production guard is active in production', function () {
        $result = onlyResult(new IndexingCheck(true, true));

        expect($result->status)->toBe(VerificationStatus::Fail);
        expect($result->summary)->toContain('guard is active');
    });

    it('says both reasons when both hold', function () {
        expect(onlyResult(new IndexingCheck(false, true))->summary)
            ->toContain('blog_public')
            ->toContain('guard is active');
    });

    it('says out loud what it cannot see', function () {
        // A report that implied it had checked the public response would be worse than
        // one that says it did not.
        expect(onlyResult(new IndexingCheck(true, false))->summary)->toContain('CDN');
    });
});

describe('salts', function () {
    it('passes on eight distinct real keys', function () {
        $result = onlyResult(new SaltsCheck(realSalts()));

        expect($result->status)->toBe(VerificationStatus::Pass);
        expect($result->details['usable'])->toBe(8);
    });

    it('fails on a missing key and names it', function () {
        $salts = realSalts();
        unset($salts['NONCE_SALT']);

        $result = onlyResult(new SaltsCheck($salts));

        expect($result->status)->toBe(VerificationStatus::Fail);
        expect($result->details['missing'])->toBe(['NONCE_SALT']);
    });

    it('fails on an empty key, which is not the same as an absent one to a caller', function () {
        $salts = realSalts();
        $salts['AUTH_KEY'] = '   ';

        expect(onlyResult(new SaltsCheck($salts))->details['missing'])->toBe(['AUTH_KEY']);
    });

    it('fails on both generated placeholders, which are defined and non-empty', function () {
        // The case a naive check misses: these are real strings of real length, and a
        // test for emptiness calls them keys.
        $salts = realSalts();
        $salts['AUTH_KEY'] = Salts::PLACEHOLDER_PREFIX . 'auth-key';
        $salts['NONCE_KEY'] = Salts::INSECURE_PREFIX . 'NONCE_KEY-' . md5('somewhere');

        $result = onlyResult(new SaltsCheck($salts));

        expect($result->status)->toBe(VerificationStatus::Fail);
        expect($result->details['placeholder'])->toBe(['AUTH_KEY', 'NONCE_KEY']);
    });

    it('fails on repeated keys and names every name that collides', function () {
        // Eight identical values are one key wearing eight hats. They are separate so a
        // stolen cookie signature is useless in the other seven places.
        $salts = realSalts();
        $salts['AUTH_SALT'] = $salts['AUTH_KEY'];

        $result = onlyResult(new SaltsCheck($salts));

        expect($result->status)->toBe(VerificationStatus::Fail);
        expect($result->details['repeated'])->toBe(['AUTH_KEY', 'AUTH_SALT']);
    });

    it('fails a key too short to be one', function () {
        $salts = realSalts();
        $salts['LOGGED_IN_KEY'] = 'x';

        expect(onlyResult(new SaltsCheck($salts))->details['too_short'])->toBe(['LOGGED_IN_KEY']);
    });

    it('never puts a value, a fragment of one, or its length in the report', function () {
        // A verification artifact is a file CI keeps and attaches to a build. A length is
        // a hint about a secret, so not even that goes in.
        $salts = realSalts();
        $salts['AUTH_SALT'] = $salts['AUTH_KEY'];
        $salts['NONCE_KEY'] = Salts::PLACEHOLDER_PREFIX . 'nonce';

        $result = onlyResult(new SaltsCheck($salts));
        $serialized = json_encode($result->toArray(), JSON_THROW_ON_ERROR);

        foreach ($salts as $value) {
            expect($serialized)->not->toContain($value);
            // A prefix long enough to be a crib, in case a future version truncated.
            expect($serialized)->not->toContain(substr($value, 0, 12));
        }

        expect(array_keys($result->details))->toBe([
            'expected',
            'usable',
            'missing',
            'placeholder',
            'too_short',
            'repeated',
        ]);
    });
});

describe('real cron', function () {
    it('passes when the pseudo-cron is off', function () {
        $result = new CronCheck(true, time(), 900)->run()[0];

        expect($result->status)->toBe(VerificationStatus::Pass);
        expect($result->details)->toBe(['disable_wp_cron' => true]);
    });

    it('fails when the pseudo-cron is on, because it depends on uncached traffic', function () {
        $result = new CronCheck(false, time(), 900)->run()[0];

        expect($result->status)->toBe(VerificationStatus::Fail);
        expect($result->summary)->toContain('uncached traffic');
    });
});

describe('cron heartbeat', function () {
    $heartbeat = static fn(mixed $value): \Studiometa\Foehn\Verification\VerificationResult => new CronCheck(
        true,
        $value,
        900,
    )->run()[1];

    it('passes a heartbeat inside the window this cadence allows', function () use ($heartbeat) {
        $result = $heartbeat(time() - 60);

        expect($result->status)->toBe(VerificationStatus::Pass);
        expect($result->details['state'])->toBe('fresh');
    });

    it('passes a heartbeat that is late by less than one missed tick plus the grace', function () use ($heartbeat) {
        // 15 minutes twice plus five minutes: a deploy landing between two ticks can
        // legitimately see one interval of silence, and this must not reject it.
        expect($heartbeat(time() - ((2 * 900) + CronCheck::GRACE_SECONDS - 30))->details['state'])->toBe('fresh');
    });

    it('fails a heartbeat past the window', function () use ($heartbeat) {
        $result = $heartbeat(time() - 7200);

        expect($result->status)->toBe(VerificationStatus::Fail);
        expect($result->details['state'])->toBe('stale');
        expect($result->summary)->toContain('wp cron event run --due-now');
    });

    it('fails a heartbeat that was never written', function () use ($heartbeat) {
        foreach ([false, null, ''] as $absent) {
            $result = $heartbeat($absent);

            expect($result->status)->toBe(VerificationStatus::Fail);
            expect($result->details['state'])->toBe('missing');
        }
    });

    it('reports a non-timestamp as its own fault, not as staleness', function () use ($heartbeat) {
        // The fix is different, and an operator told "stale" would go looking at cron.
        $result = $heartbeat('not-a-timestamp');

        expect($result->status)->toBe(VerificationStatus::Fail);
        expect($result->details['state'])->toBe('invalid');
    });

    it('does not treat a clock that ran backwards as a run in the future', function () use ($heartbeat) {
        expect($heartbeat(time() + 3600)->details['state'])->toBe('fresh');
    });

    it('puts no timestamp and no age in the report, only a state and the window', function () {
        // A raw age changes on every run, so an artifact carrying one could not be
        // diffed against the last good one. The specification rules out timestamps for
        // the same reason.
        $recorded = time() - 60;
        $result = new CronCheck(true, $recorded, 900)->run()[1];

        expect(array_keys($result->details))->toBe(['state', 'maximum_age_seconds']);
        expect(json_encode($result->toArray(), JSON_THROW_ON_ERROR))->not->toContain((string) $recorded);
    });

    it('widens the window with the configured cadence', function () {
        $stale = time() - 7200;

        expect(new CronCheck(true, $stale, 900)->run()[1]->details['state'])->toBe('stale');
        // Hourly: two hours plus the grace, so the same value is still fresh.
        expect(new CronCheck(true, $stale, 3600)->run()[1]->details['state'])->toBe('fresh');
    });
});

describe('cron backlog', function () {
    it('passes when nothing is late beyond the threshold', function () {
        // Every site between two ticks has something a little late. Lateness alone says
        // nothing, which is why the threshold exists.
        $result = new CronCheck(true, time(), 900, ['wp_version_check' => 120])->run()[2];

        expect($result->status)->toBe(VerificationStatus::Pass);
        expect($result->details['overdue'])->toBe(0);
    });

    it('fails when an event is overdue past the threshold, and names the hooks', function () {
        // What the heartbeat cannot tell you: a runner passing promptly while one slow
        // job blocks everything behind it looks perfectly alive.
        $result = new CronCheck(true, time(), 900, [
            'action_scheduler_run_queue' => 86400,
            'wp_version_check' => 60,
            'foehn_sweep' => 90000,
        ])->run()[2];

        expect($result->status)->toBe(VerificationStatus::Fail);
        expect($result->details['overdue'])->toBe(2);
        expect($result->details['hooks'])->toBe(['action_scheduler_run_queue', 'foehn_sweep']);
    });

    it('reports the hooks sorted, so two runs of one site produce one report', function () {
        $result = new CronCheck(true, time(), 900, ['zzz' => 90000, 'aaa' => 90000])->run()[2];

        expect($result->details['hooks'])->toBe(['aaa', 'zzz']);
    });

    it('puts no lateness in seconds in the report', function () {
        $result = new CronCheck(true, time(), 900, ['slow' => 86400])->run()[2];

        expect(json_encode($result->toArray(), JSON_THROW_ON_ERROR))->not->toContain('86400');
    });
});

describe('page cache storage', function () {
    beforeEach(function () {
        $this->root = pageCacheRoot();
    });

    afterEach(function () {
        removeTestDirectory($this->root);
    });

    it('passes an active cache whose storage is writable', function () {
        $config = new PageCacheConfig(enabled: true, path: $this->root);
        $result = onlyResult(new PageCacheCheck($config, new Store($config)));

        expect($result->status)->toBe(VerificationStatus::Pass);
        expect($result->details)->toBe([
            'configured' => true,
            'effective' => true,
            'root_contained' => true,
            'root_writable' => true,
        ]);
    });

    it('passes a disabled cache, and reports what an earlier release left behind', function () {
        // A project is allowed not to want a page cache. What the gate has to say is that
        // the stored pages are still there and still clearable.
        $config = new PageCacheConfig(enabled: false, path: $this->root);
        $store = new Store($config);
        $store->put(CacheKey::create('example.com', '/'), '<html>home</html>');
        $store->put(CacheKey::create('example.com', '/blog/'), '<html>blog</html>');

        $result = onlyResult(new PageCacheCheck($config, $store));

        expect($result->status)->toBe(VerificationStatus::Pass);
        expect($result->details['stale_pages'])->toBe(2);
        expect($result->summary)->toContain('cache:clear');
    });

    it('passes a disabled cache with nothing in it, without mentioning stale pages', function () {
        $config = new PageCacheConfig(enabled: false, path: $this->root);

        expect(onlyResult(new PageCacheCheck($config, new Store($config)))->summary)
            ->toBe('The page cache is disabled and nothing is stored.');
    });

    it('fails a cache enabled but excluded from production by its own config', function () {
        // The setting says yes and the site it is deployed to is excluded, so nothing is
        // cached and nobody said so.
        $config = new PageCacheConfig(enabled: true, path: $this->root, environments: ['staging']);
        $result = onlyResult(new PageCacheCheck($config, new Store($config)));

        expect($result->status)->toBe(VerificationStatus::Fail);
        expect($result->summary)->toContain('excludes production');
    });

    it('fails an enabled cache whose directory cannot be written', function () {
        // The fault this check exists for, and it is silent: the site stays correct and
        // renders every page every time. Usually root-owned files from WP-CLI run as root.
        mkdir($this->root, 0o555, true);

        $config = new PageCacheConfig(enabled: true, path: $this->root);
        $result = onlyResult(new PageCacheCheck($config, new Store($config)));

        expect($result->status)->toBe(VerificationStatus::Fail);
        expect($result->details['root_writable'])->toBeFalse();
        expect($result->summary)->toContain('root-owned');

        chmod($this->root, 0o755);
    })->skipOnWindows();

    it('accepts a root that does not exist yet, because the first request creates it', function () {
        $config = new PageCacheConfig(enabled: true, path: $this->root . '/not/created/yet');

        expect(onlyResult(new PageCacheCheck($config, new Store($config)))->status)->toBe(VerificationStatus::Pass);
    });

    it('fails an active cache in the bucket when no bucket is defined', function () {
        // The suite defines no S3_UPLOADS_BUCKET: nothing would be stored.
        $config = new PageCacheConfig(enabled: true, path: '/nonexistent', storage: PageCacheStorage::Bucket);
        $result = onlyResult(new PageCacheCheck($config, BucketStore::forUploads($config)));

        expect($result->status)->toBe(VerificationStatus::Fail);
        expect($result->details['storage'])->toBe('bucket');
        expect($result->details['bucket_defined'])->toBeFalse();
    });

    it('passes an active cache in the bucket without checking a directory', function () {
        $config = new PageCacheConfig(enabled: true, path: '/nonexistent', storage: PageCacheStorage::Bucket);
        $store = new BucketStore(
            $config,
            static fn() => throw new RuntimeException('not used'),
            's3://media/cache/pages',
        );
        $result = onlyResult(new PageCacheCheck($config, $store));

        expect($result->status)->toBe(VerificationStatus::Pass);
        expect($result->details['bucket_defined'])->toBeTrue();
    });

    it('puts no filesystem path in the report', function () {
        $config = new PageCacheConfig(enabled: true, path: $this->root);
        $result = onlyResult(new PageCacheCheck($config, new Store($config)));

        expect(json_encode($result->toArray(), JSON_THROW_ON_ERROR))->not->toContain($this->root);
    });
});

describe('page cache snippet', function () {
    it('fails when a snippet carries another policy', function () {
        $result = onlyResult(new PageCacheSnippetCheck([
            'config/nginx/page-cache.conf' => false,
            '.ddev/nginx/foehn-page-cache.conf' => true,
        ]));

        expect($result->status)->toBe(VerificationStatus::Fail);
        expect($result->summary)->toContain('config/nginx/page-cache.conf was generated from a different config');
        expect($result->details['stale'])->toBe(['config/nginx/page-cache.conf']);
    });

    it('passes when every snippet is current', function () {
        $result = onlyResult(new PageCacheSnippetCheck(['config/nginx/page-cache.conf' => true]));

        expect($result->status)->toBe(VerificationStatus::Pass);
    });

    it('passes a project with no snippet', function () {
        $result = onlyResult(new PageCacheSnippetCheck([]));

        expect($result->status)->toBe(VerificationStatus::Pass);
        expect($result->summary)->toContain('No nginx page cache snippet');
    });
});

describe('public files', function () {
    beforeEach(function () {
        $this->project = sys_get_temp_dir() . '/foehn-tests/' . uniqid('public-files-', true);
        mkdir($this->project . '/public/.well-known', 0o777, true);
        mkdir($this->project . '/web/.well-known', 0o777, true);

        $this->write = function (string $path, string $content): void {
            file_put_contents($this->project . '/' . $path, $content);
        };

        $this->check = fn(): PublicFilesCheck => new PublicFilesCheck(
            'public',
            $this->project . '/public',
            $this->project . '/web',
        );
    });

    afterEach(function () {
        removeTestDirectory($this->project);
    });

    it('passes when every file of the public directory is in the web root', function () {
        ($this->write)('public/robots.txt', 'robots');
        ($this->write)('public/.well-known/security.txt', 'security');
        ($this->write)('web/robots.txt', 'robots');
        ($this->write)('web/.well-known/security.txt', 'security');

        $result = onlyResult(($this->check)());

        expect($result->status)->toBe(VerificationStatus::Pass);
        expect($result->details)->toBe([
            'directory' => 'public',
            'files' => 2,
            'missing' => [],
            'different' => [],
        ]);
    });

    it('fails on a file missing from the web root, and names it', function () {
        ($this->write)('public/.user.ini', 'auto_prepend_file = waf.php');
        ($this->write)('public/robots.txt', 'robots');
        ($this->write)('web/robots.txt', 'robots');

        $result = onlyResult(($this->check)());

        expect($result->status)->toBe(VerificationStatus::Fail);
        expect($result->details['missing'])->toBe(['.user.ini']);
        expect($result->summary)->toContain('composer install');
    });

    it('fails on a file the web root holds in another version', function () {
        // A deploy that changed public/ and skipped `composer install`, or a public file
        // the installer refused because the installer owns its name.
        ($this->write)('public/index.php', '<?php echo "project";');
        ($this->write)('web/index.php', '<?php require "wp/wp-blog-header.php";');

        $result = onlyResult(($this->check)());

        expect($result->status)->toBe(VerificationStatus::Fail);
        expect($result->details['different'])->toBe(['index.php']);
    });

    it('passes a project without a public directory', function () {
        $result = onlyResult(new PublicFilesCheck('public', null, $this->project . '/web'));

        expect($result->status)->toBe(VerificationStatus::Pass);
        expect($result->details['files'])->toBe(0);
    });

    it('puts no filesystem path in the report', function () {
        ($this->write)('public/robots.txt', 'robots');

        $result = onlyResult(($this->check)());

        expect(json_encode($result->toArray(), JSON_THROW_ON_ERROR))->not->toContain($this->project);
    });
});

describe('the heartbeat option both halves read', function () {
    it('is the one name the heartbeat event writes and verification reads', function () {
        // Stated once, in Cron\Heartbeat, so the event and this profile cannot
        // drift onto two option names — which would make a healthy site fail the gate.
        expect(Heartbeat::OPTION)->toBe('foehn_cron_last_run');
    });
});

describe('migrations-pending', function () {
    it('passes when the project has no migration', function () {
        $result = onlyResult(new MigrationsCheck([], 0));

        expect($result->name)->toBe('migrations-pending');
        expect($result->status)->toBe(VerificationStatus::Pass);
        expect($result->summary)->toBe('The project has no migration.');
    });

    it('passes when every migration has run', function () {
        $result = onlyResult(new MigrationsCheck([], 3));

        expect($result->status)->toBe(VerificationStatus::Pass);
        expect($result->details)->toBe(['migrations' => 3, 'pending' => []]);
    });

    it('fails and names each migration that has not run', function () {
        $result = onlyResult(new MigrationsCheck(['2026-11-10_move_shop_option', '2026-11-20_rebuild_index'], 3));

        expect($result->status)->toBe(VerificationStatus::Fail);
        expect($result->summary)
            ->toBe('2 migrations have not run. Run `wp foehn migrate --force` in the release step.');
        expect($result->details['pending'])->toBe(['2026-11-10_move_shop_option', '2026-11-20_rebuild_index']);
    });
});

describe('error-reporting', function () {
    it('passes when the Sentry adapter has a client with a DSN', function () {
        $result = onlyResult(new ReportingCheck([Sentry::class], sentryClient: true, openTelemetrySdk: false));

        expect($result->status)->toBe(VerificationStatus::Pass);
        expect($result->details)->toBe([
            'reporters' => [Sentry::class],
            'sentry_client' => true,
            'opentelemetry_sdk' => false,
        ]);
    });

    it('passes when the OpenTelemetry adapter has the SDK', function () {
        $result = onlyResult(new ReportingCheck([OpenTelemetry::class], sentryClient: false, openTelemetrySdk: true));

        expect($result->status)->toBe(VerificationStatus::Pass);
    });

    it('fails when the Sentry adapter has no client with a DSN, and names the class', function () {
        $result = onlyResult(
            new ReportingCheck([RecordingReporter::class, Sentry::class], sentryClient: false, openTelemetrySdk: true),
        );

        expect($result->status)->toBe(VerificationStatus::Fail);
        expect($result->summary)->toContain(Sentry::class)->toContain('DSN')->not->toContain(RecordingReporter::class);
    });

    it('fails when the OpenTelemetry adapter has no SDK, and names the class', function () {
        $result = onlyResult(new ReportingCheck([OpenTelemetry::class], sentryClient: true, openTelemetrySdk: false));

        expect($result->status)->toBe(VerificationStatus::Fail);
        expect($result->summary)->toContain(OpenTelemetry::class)->toContain('OTEL_*');
    });

    it('says both reasons when both adapters send nothing', function () {
        $result = onlyResult(
            new ReportingCheck([OpenTelemetry::class, Sentry::class], sentryClient: false, openTelemetrySdk: false),
        );

        expect($result->status)->toBe(VerificationStatus::Fail);
        expect($result->summary)->toContain(Sentry::class)->toContain(OpenTelemetry::class);
    });

    it('passes on a project reporter, whose backend it cannot see', function () {
        $result = onlyResult(
            new ReportingCheck([RecordingReporter::class], sentryClient: false, openTelemetrySdk: false),
        );

        expect($result->status)->toBe(VerificationStatus::Pass);
    });

    it('passes with no reporter when wp-sentry started a client', function () {
        $result = onlyResult(new ReportingCheck([], sentryClient: true, openTelemetrySdk: false));

        expect($result->status)->toBe(VerificationStatus::Pass);
    });

    it('warns, and does not fail, when the site has no error reporting at all', function () {
        // A new project sees this until it adds a reporter: a warning, so the starter
        // still passes its release gate.
        $result = onlyResult(new ReportingCheck([], sentryClient: false, openTelemetrySdk: true));

        expect($result->status)->toBe(VerificationStatus::Warn);
        expect($result->summary)->toContain('no error reporting');
    });
});

describe('twig cache', function () {
    it('passes when the cache is on and Twig can write it', function () {
        $result = onlyResult(new TwigCacheCheck(enabled: true, writable: true));

        expect($result->status)->toBe(VerificationStatus::Pass);
        expect($result->details)->toBe(['enabled' => true, 'writable' => true]);
    });

    it('fails when the cache is on and Twig cannot write it', function () {
        // Twig stops the render when it cannot write a compiled template, so the site
        // fails, not only gets slower.
        $result = onlyResult(new TwigCacheCheck(enabled: true, writable: false));

        expect($result->status)->toBe(VerificationStatus::Fail);
        expect($result->summary)->toContain('not writable');
    });

    it('passes when a project turned the cache off', function () {
        $result = onlyResult(new TwigCacheCheck(enabled: false, writable: false));

        expect($result->status)->toBe(VerificationStatus::Pass);
        expect($result->details)->toBe(['enabled' => false]);
    });
});
