<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Verification\Production;

use InvalidArgumentException;
use OpenTelemetry\API\Globals;
use OpenTelemetry\API\Trace\NoopTracerProvider;
use Sentry\SentrySdk;
use Studiometa\Foehn\Config\PageCacheConfig;
use Studiometa\Foehn\Config\TimberConfig;
use Studiometa\Foehn\Contracts\MigratesUp;
use Studiometa\Foehn\Cron\Heartbeat;
use Studiometa\Foehn\Errors\Reporting;
use Studiometa\Foehn\Helpers\Env;
use Studiometa\Foehn\Indexing\IndexingProtection;
use Studiometa\Foehn\Migrations\MigrationCatalog;
use Studiometa\Foehn\Migrations\MigrationHistory;
use Studiometa\Foehn\PageCache\PageStore;
use Studiometa\Foehn\PageCache\ServerConfig\InstalledSnippets;
use Studiometa\Foehn\PageCache\ServerConfig\NginxSnippet;
use Studiometa\Foehn\PageCache\ServerConfig\SnippetPolicy;
use Studiometa\Foehn\Security\Salts;
use Studiometa\Foehn\Verification\VerificationProfile;
use Studiometa\Foehn\Verification\VerificationReport;
use Studiometa\Foehn\Views\TwigCache;

/**
 * Runs the `production` profile, and is the only place its checks read the world.
 *
 * The split is what makes the profile testable. `WP_DEBUG`, `DISABLE_WP_CRON` and the
 * eight salts are constants, and a constant cannot be varied inside one PHP process —
 * so a check that read them itself could only be tested by spawning a subprocess per
 * fixture, and the specification asks for a fixture per failure. Every check therefore
 * takes plain values through its constructor, and every `defined()`, `getenv()` and
 * `get_option()` in the profile is in this file, or in a class it is given, such as
 * {@see MigrationHistory}.
 *
 * The profile owns which checks it runs. There is no flag to run a subset: a release
 * gate that can be narrowed is a release gate that will be narrowed on the day it fails.
 * And it does not adapt to the site it finds — run against staging it fails at the first
 * check, on purpose, because a gate that relaxed its rules when the site said "staging"
 * would wave through a production machine whose environment was simply mislabelled.
 */
final readonly class ProductionChecks
{
    /**
     * How often the real cron passes, per `FOEHN_CRON_SCHEDULE`.
     *
     * The names are busybox's `/etc/periodic/*` directories, which is what
     * `docker/wordpress/entrypoint.d/85-wp-cron.sh` validates against and symlinks into.
     * A value that is not one of these never gets scheduled at all, so the default here
     * matches the entrypoint's rather than guessing something safer. A host outside the
     * image that runs its cron every minute keeps the default: the window is a maximum.
     *
     * @var array<string, int>
     */
    public const CADENCES = [
        '15min' => 900,
        'hourly' => 3600,
        'daily' => 86_400,
        'weekly' => 604_800,
        'monthly' => 2_592_000,
    ];

    public const DEFAULT_CADENCE = '15min';

    public function __construct(
        private PageCacheConfig $config,
        private PageStore $store,
        private IndexingProtection $indexing,
        private MigrationCatalog $migrations,
        private MigrationHistory $history,
        private Reporting $reporting,
        private TimberConfig $timber,
        private TwigCache $twigCache,
    ) {}

    public function run(): VerificationReport
    {
        $checks = [
            new EnvironmentCheck(Env::get()),
            new DebugCheck(Env::isDebug(), self::flag('WP_DEBUG_DISPLAY')),
            new IndexingCheck(self::wordpressIndexingEnabled(), $this->indexing->isActive()),
            new SaltsCheck(self::salts()),
            new CronCheck(
                self::flag('DISABLE_WP_CRON'),
                self::rawHeartbeat(),
                self::cadenceSeconds(),
                self::overdueEvents(),
            ),
            new PageCacheCheck($this->config, $this->store),
            new PageCacheSnippetCheck($this->installedSnippets()),
            new TwigCacheCheck($this->timber->cachesTwig(), $this->twigCache->isWritable()),
            self::publicFiles(),
            $this->migrationsCheck(),
            new ReportingCheck($this->reporting->reporterClasses(), self::sentryClient(), self::openTelemetrySdk()),
        ];

        $results = [];

        foreach ($checks as $check) {
            foreach ($check->run() as $result) {
                $results[] = $result;
            }
        }

        return new VerificationReport(VerificationProfile::Production, $results);
    }

    /**
     * The migrations that have not run on this site, from the `foehn_migrations` option.
     */
    private function migrationsCheck(): MigrationsCheck
    {
        $migrations = $this->migrations->all();
        $pending = $this->history->pending($migrations);

        return new MigrationsCheck(
            array_map(static fn(MigratesUp $migration): string => $migration->name, $pending),
            count($migrations),
        );
    }

    /**
     * The nginx page-cache snippets of the project, and whether each one is current.
     *
     * A config the snippet generator refuses has no current hash, so every snippet
     * found reads as stale: `wp foehn cache:config` would say why.
     *
     * @return array<string, bool>
     */
    private function installedSnippets(): array
    {
        $root = SnippetPolicy::documentRoot();

        if ($root === null) {
            return [];
        }

        try {
            $hash = new NginxSnippet($this->config)->hash();
        } catch (InvalidArgumentException) {
            $hash = '';
        }

        return InstalledSnippets::nginx(dirname($root), $hash);
    }

    /**
     * The public files check, against the directory `extra.foehn.public-dir` names.
     *
     * The web root is the parent of `WP_CONTENT_DIR` and the project root is its parent,
     * as the generated `wp-config.php` lays them out. The option is read from the
     * project's `composer.json`, where the installer reads it.
     */
    private static function publicFiles(): PublicFilesCheck
    {
        $webRoot = defined('WP_CONTENT_DIR') ? dirname((string) constant('WP_CONTENT_DIR')) : '';
        $projectRoot = dirname($webRoot);
        $directory = 'public';
        $composer = $projectRoot . '/composer.json';

        if ($webRoot !== '' && is_file($composer)) {
            $json = json_decode((string) file_get_contents($composer), true);
            $configured = is_array($json) ? $json['extra']['foehn']['public-dir'] ?? null : null;
            $directory = is_string($configured) && $configured !== '' ? $configured : $directory;
        }

        return new PublicFilesCheck($directory, self::publicSource($projectRoot, $directory, $webRoot), $webRoot);
    }

    /**
     * The real path of the public directory, or null when the installer would not copy it.
     *
     * The same refusals as the installer's: a directory outside the project, or one that
     * overlaps the web root.
     */
    private static function publicSource(string $projectRoot, string $directory, string $webRoot): ?string
    {
        $source = realpath($projectRoot . '/' . $directory);
        $project = realpath($projectRoot);
        $web = realpath($webRoot);

        if ($source === false || $project === false || $web === false) {
            return null;
        }

        $inside = static fn(string $path, string $parent): bool => str_starts_with($path, $parent . '/');

        if (!$inside($source, $project) || $source === $web || $inside($source, $web) || $inside($web, $source)) {
            return null;
        }

        return $source;
    }

    /**
     * Whether the current Sentry hub has a client with a DSN.
     *
     * wp-sentry or `\Sentry\init()` binds the client before Føhn boots. A client with no
     * DSN sends nothing, so it counts as no client.
     */
    private static function sentryClient(): bool
    {
        if (!class_exists(SentrySdk::class)) {
            return false;
        }

        return SentrySdk::getCurrentHub()->getClient()?->getOptions()->getDsn() !== null;
    }

    /**
     * Whether the OpenTelemetry SDK gives the tracer provider.
     *
     * Without the SDK, or with the SDK autoloader off, the API gives its no-op provider.
     */
    private static function openTelemetrySdk(): bool
    {
        return class_exists(Globals::class) && !Globals::tracerProvider() instanceof NoopTracerProvider;
    }

    /**
     * A boolean constant, read through `constant()`.
     *
     * The WordPress stubs declare `WP_DEBUG` as literal `false`, which the analyser then
     * folds away — so the bare constant would be a comparison it proves always true.
     */
    private static function flag(string $name): bool
    {
        return defined($name) && (bool) constant($name);
    }

    /**
     * Whether WordPress is willing to be indexed.
     *
     * `blog_public` is core's own switch and it lives in the database, which is how a
     * production site ends up de-indexed by a row nobody remembers writing: staging
     * databases get copied to production and "Discourage search engines" travels with
     * them.
     */
    private static function wordpressIndexingEnabled(): bool
    {
        return function_exists('get_option') && (bool) get_option('blog_public');
    }

    /**
     * The eight keys, or null for each one that is not defined.
     *
     * @return array<string, string|null>
     */
    private static function salts(): array
    {
        $values = [];

        foreach (Salts::NAMES as $name) {
            $values[$name] = defined($name) ? (string) constant($name) : null;
        }

        return $values;
    }

    /**
     * The heartbeat option exactly as stored.
     *
     * Raw rather than through {@see Heartbeat::recordedAt()}, which collapses "never
     * written" and "not a timestamp" into one null. Those are different faults with
     * different fixes, and {@see CronCheck} reports them separately.
     */
    private static function rawHeartbeat(): mixed
    {
        return function_exists('get_option') ? get_option(Heartbeat::OPTION) : false;
    }

    private static function cadenceSeconds(): int
    {
        $schedule = getenv('FOEHN_CRON_SCHEDULE');
        $schedule = is_string($schedule) && $schedule !== '' ? $schedule : self::DEFAULT_CADENCE;

        return self::CADENCES[$schedule] ?? self::CADENCES[self::DEFAULT_CADENCE];
    }

    /**
     * How late each overdue hook is, in seconds, keyed by hook name.
     *
     * `_get_cron_array()` rather than `wp_get_ready_cron_jobs()`: the latter applies
     * core's own gate and answers an empty array when the pseudo-cron is disabled, which
     * on a production site is always. The private function is the only reading of the
     * queue that survives `DISABLE_WP_CRON`.
     *
     * The worst offender per hook is what is kept. A hook scheduled every minute and
     * running late has one entry per missed minute, and reporting all of them would say
     * "four hundred events overdue" about one job.
     *
     * @return array<string, int>
     */
    private static function overdueEvents(): array
    {
        if (!function_exists('_get_cron_array')) {
            return [];
        }

        $now = time();
        $overdue = [];

        foreach (_get_cron_array() as $timestamp => $hooks) {
            $late = $now - (int) $timestamp;

            if ($late <= 0) {
                continue;
            }

            // No shape guard: core declares the queue as `timestamp => hook => key => args`,
            // and a defensive `is_array()` against a declared array is a condition static
            // analysis proves dead — which is a worse thing to carry than the case it
            // imagines.
            foreach (array_keys($hooks) as $hook) {
                $name = (string) $hook;
                $overdue[$name] = max($overdue[$name] ?? 0, $late);
            }
        }

        return $overdue;
    }
}
