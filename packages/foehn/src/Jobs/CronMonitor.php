<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Jobs;

/**
 * The Sentry cron monitor of an `#[AsCron]` class: its slug and its schedule.
 *
 * The schedule is the one of the attribute: an interval in seconds, or a cron
 * expression that the site timezone reads.
 */
final readonly class CronMonitor
{
    /** The longest slug that Sentry accepts. */
    public const int MAX_SLUG_LENGTH = 50;

    /** The shortest interval that Sentry can monitor, in seconds. */
    public const int MIN_INTERVAL = 60;

    public function __construct(
        public string $slug,
        public ?int $intervalSeconds = null,
        public ?string $expression = null,
    ) {}

    /**
     * The slug of a hook name: lowercase, each run of other characters than letters,
     * digits, `_` and `-` as one `-`, cut to 50 characters.
     *
     * `foehn/app/jobs/import_products` gives `foehn-app-jobs-import_products`.
     */
    public static function slugFromHook(string $hook): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9_-]+/', '-', strtolower($hook)), '-');

        return rtrim(substr($slug, 0, self::MAX_SLUG_LENGTH), '-');
    }

    /**
     * Whether Sentry accepts the slug: 1 to 50 lowercase letters, digits, `_` or `-`.
     */
    public static function isValidSlug(string $slug): bool
    {
        return preg_match('/^[a-z0-9_-]{1,50}$/', $slug) === 1;
    }
}
