<?php

declare(strict_types=1);

namespace Demo\Jobs;

use Studiometa\Foehn\Attributes\AsCron;

/**
 * At midnight on 1 January, in the site timezone, empty the page cache.
 *
 * The footer prints the year. A page cached on 31 December keeps last year's until
 * its TTL ends, eight hours later. No content changes at midnight, so no purge would
 * remove it.
 *
 * A cron expression, because the time matters. Føhn reads it in the timezone of
 * Settings > General, which SettingsSeeder sets to Europe/Paris: midnight in Paris on
 * 1 January is 23:00 UTC on 31 December. The action is the public one of the page
 * cache, so this class needs no reference to the cache. With `warmAfterPurge` on, the
 * flush queues the warm-up of the sitemap.
 *
 * `monitor: true` asks a Sentry reporter (a class that extends `SentryReporter`) for a
 * Sentry cron monitor, with the slug `foehn-demo-jobs-flush_page_cache_at_new_year`, the
 * same expression and the site timezone. A run that does not start or that fails then
 * opens a Sentry issue. The demo has no Sentry reporter, so the flag does nothing here.
 */
#[AsCron('0 0 1 1 *', group: 'demo', monitor: true)]
final class FlushPageCacheAtNewYear
{
    public function __invoke(): void
    {
        do_action('foehn/page_cache/flush');
    }
}
