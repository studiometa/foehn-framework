<?php

declare(strict_types=1);

namespace Studiometa\Foehn\PageCache;

use Studiometa\Foehn\Config\PageCacheConfig;
use Studiometa\Foehn\Contracts\JobDispatcher;
use Studiometa\Foehn\Settings\Settings;
use WP_Post;
use WP_Term;

/**
 * When to invalidate, and doing it once.
 *
 * A cache that serves stale pages is worse than no cache, which is why the purge rules
 * exist before anything reads a file rather than after. Which URLs a change makes stale
 * is {@see PurgeTargets}' question; this class decides when to ask it, and batches the
 * answer.
 *
 * Targets are collected in a set during the request and acted on once, on `shutdown`. A
 * bulk edit, a WP-CLI import or an ACF options save touching forty posts would otherwise
 * run the same recursive delete forty times, and the fortieth would be walking
 * directories the first had already removed.
 *
 * The deletion itself belongs to {@see Invalidator}, which every other caller uses too.
 * This class decides *when* and *what*; it does not build a cache key or touch a file.
 *
 * With `PageCacheConfig::$warmAfterPurge` on, the commit also queues the warm-up, after
 * the deletion, so a warm request cannot reach a page before it is gone: one
 * {@see WarmUrl} job for each purged URL. After a full flush, {@see Invalidator::flush()}
 * queues one {@see WarmSitemap} job. Nothing is queued when Action Scheduler is missing.
 *
 * Two escape hatches are actions rather than methods, so a plugin, a CDN integration or
 * a project's own code can reach them without a class reference:
 *
 * ```php
 * do_action('foehn/page_cache/purge_post', $postId);
 * do_action('foehn/page_cache/flush');
 * ```
 *
 * A bulk job pauses it with {@see pause()}, or with the `foehn/page_cache/pause` and
 * `foehn/page_cache/resume` actions. While paused, a change is recorded and nothing is
 * queued; the end of the outermost pause empties the whole cache once.
 */
final class Purger
{
    /**
     * Options whose value the whole site renders from.
     *
     * @var list<string>
     */
    private const FLUSHING_OPTIONS = [
        'home',
        'siteurl',
        'blogname',
        'blogdescription',
        'page_on_front',
        'page_for_posts',
        'show_on_front',
        'posts_per_page',
        'permalink_structure',
    ];

    /**
     * URL => whether its `page/**` subtree goes with it.
     *
     * @var array<string, bool>
     */
    private array $targets = [];

    private bool $flushQueued = false;

    /**
     * How many pauses are open: a pause can run inside another one.
     */
    private int $pauses = 0;

    /**
     * Whether a hook reported a change while paused.
     */
    private bool $changed = false;

    private PurgeTargets $resolver;

    public function __construct(
        private readonly PageCacheConfig $config,
        private readonly Invalidator $invalidator,
        private readonly Warmer $warmer,
        private readonly JobDispatcher $dispatcher,
        ?PurgeTargets $resolver = null,
    ) {
        $this->resolver = $resolver ?? new PurgeTargets();
    }

    /**
     * Wire every hook that can make a stored page wrong.
     */
    public function register(): void
    {
        // Targeted: something about one post changed.
        add_action('save_post', $this->purgePost(...), 10, 1);
        add_action('deleted_post', $this->purgePost(...), 10, 1);
        // `deleted_post` fires after the row is gone, and `get_permalink()` then has
        // nothing to build a URL from. This is the last moment the URL still exists.
        add_action('before_delete_post', $this->purgePost(...), 10, 1);
        add_action('wp_trash_post', $this->purgePost(...), 10, 1);
        add_action('untrash_post', $this->purgePost(...), 10, 1);
        add_action('attachment_updated', $this->purgePost(...), 10, 1);
        add_action('comment_post', $this->purgeComment(...), 10, 1);
        add_action('transition_comment_status', $this->purgeCommentTransition(...), 10, 3);
        add_action('edited_term', $this->purgeTerm(...), 10, 3);
        // Four arguments, because `delete_term` fires after the row is gone and only
        // its fourth — the deleted WP_Term — can still build the archive URL.
        add_action('delete_term', $this->purgeTerm(...), 10, 4);

        // Full flush: something about every page changed.
        add_action('switch_theme', $this->queueFlush(...));
        add_action('customize_save_after', $this->queueFlush(...));
        add_action('wp_update_nav_menu', $this->queueFlush(...));
        add_action('activated_plugin', $this->queueFlush(...));
        add_action('deactivated_plugin', $this->queueFlush(...));
        add_action('update_option_permalink_structure', $this->queueFlush(...));
        add_action('updated_option', $this->onUpdatedOption(...), 10, 1);
        add_action('acf/save_post', $this->onAcfSave(...), 20, 1);

        // For everyone else.
        add_action('foehn/page_cache/purge_post', $this->purgePost(...), 10, 1);
        add_action('foehn/page_cache/flush', $this->queueFlush(...));
        // No argument: `do_action()` without one passes '', which reads as false.
        add_action('foehn/page_cache/pause', $this->hold(...), 10, 0);
        add_action('foehn/page_cache/resume', $this->release(...), 10, 0);

        // Late, so a plugin that purges on `shutdown` too has already spoken.
        add_action('shutdown', $this->commit(...), 999);
    }

    /**
     * Queue a post's page and every archive it appears in.
     *
     * The resolved list passes through the `foehn/page_cache/purge_urls` filter before
     * anything is queued, so a project can add the page whose staleness only it knows
     * about — and drop one it knows is safe.
     */
    public function purgePost(int|string|WP_Post $post): void
    {
        $resolved = self::resolvePost($post);

        if ($resolved === null) {
            return;
        }

        $urls = $this->resolver->forPost($resolved);

        if ($urls === null) {
            // A post with a long tail of terms: rebuilding beats enumerating.
            $this->queueFlush();

            return;
        }

        $this->queue($this->filter($urls, $resolved), $urls);
    }

    /**
     * Queue the post a new comment was left on.
     */
    public function purgeComment(int|string $commentId): void
    {
        $comment = self::resolveComment((int) $commentId);

        if ($comment === null) {
            return;
        }

        $this->purgeCommentPost($comment);
    }

    /**
     * Queue the post a comment moved into or out of moderation on.
     */
    public function purgeCommentTransition(string $new, string $old, object $comment): void
    {
        if ($new === $old) {
            return;
        }

        $this->purgeCommentPost($comment);
    }

    /**
     * Queue a term's archive, and the front pages a term rename shows on.
     */
    public function purgeTerm(
        int|string|WP_Term $term,
        int|string $termTaxonomyId = 0,
        string $taxonomy = '',
        mixed $deletedTerm = null,
    ): void {
        $subject = $deletedTerm instanceof WP_Term ? $deletedTerm : $term;
        $urls = $this->resolver->forTerm($subject, $taxonomy);

        $this->queue(array_keys($urls), $urls);
    }

    /**
     * Queue one URL.
     */
    public function purgeUrl(string $url, bool $paginated = false): void
    {
        $this->target($url, $paginated);
    }

    /**
     * Run a bulk write with the purges paused, and empty the whole cache once after it.
     *
     * While the callback runs, every purge hook records that something changed, and
     * queues no URL and deletes no file. When the callback returns or throws, and
     * something changed, the cache is emptied once — unless `$commit` is false, for a
     * job split over several requests that flushes itself at the end. The exception
     * of the callback is thrown again. Inside another pause, only the end of the
     * outermost one empties the cache, with the `$commit` of that one.
     *
     * Returns whether something changed while the callback ran.
     */
    public function pause(callable $callback, bool $commit = true): bool
    {
        $outer = $this->changed;
        $this->changed = false;
        $this->hold();

        try {
            $callback();
        } finally {
            $changed = $this->changed;
            $this->changed = $outer || $changed;
            $this->release($commit);
        }

        return $changed;
    }

    /**
     * Whether a pause is open: a warmer that listens to purges can skip its work.
     */
    public function isPaused(): bool
    {
        return $this->pauses > 0;
    }

    /**
     * Replace every queued target with a full flush.
     */
    public function queueFlush(): void
    {
        if ($this->isPaused()) {
            $this->changed = true;

            return;
        }

        $this->flushQueued = true;
        $this->targets = [];
    }

    /**
     * Whether a flush is queued.
     */
    public function isFlushQueued(): bool
    {
        return $this->flushQueued;
    }

    /**
     * The URLs queued so far.
     *
     * @return list<string>
     */
    public function targets(): array
    {
        $urls = array_keys($this->targets);
        sort($urls);

        return $urls;
    }

    /**
     * Act on everything queued, once.
     */
    public function commit(): void
    {
        // A pause still open on `shutdown`: a resume that never came, or a fatal
        // error inside the callback. Its changes are not left in the cache.
        if ($this->isPaused()) {
            $this->pauses = 0;
            $this->flushQueued = $this->flushQueued || $this->changed;
            $this->changed = false;
        }

        if ($this->flushQueued) {
            // The invalidator queues the sitemap warm-up of a full flush itself.
            $this->flushQueued = false;
            $this->invalidator->flush();

            return;
        }

        $targets = $this->targets;
        $this->targets = [];

        foreach ($targets as $url => $paginated) {
            // A null answer is a URL that cannot become a cache key, which means no file
            // was ever written for it. There is nothing to purge and nobody to report it
            // to: this runs on `shutdown`, with the response already on its way out.
            $this->invalidator->forgetUrl($url, $paginated);
        }

        if (!$this->warmsAfterPurge()) {
            return;
        }

        // The URL alone: its `page/**` subtree fills again from traffic.
        foreach ($this->warmer->warmable(array_keys($targets)) as $url) {
            $this->dispatcher->dispatch(new WarmUrl($url));
        }
    }

    /**
     * Open a pause.
     */
    private function hold(): void
    {
        $this->pauses++;
    }

    /**
     * Close a pause, and empty the cache when it was the outermost one and something
     * changed.
     */
    private function release(bool $commit = true): void
    {
        if (!$this->isPaused()) {
            return;
        }

        $this->pauses--;

        if ($this->isPaused()) {
            return;
        }

        $changed = $this->changed;
        $this->changed = false;

        if ($changed && $commit) {
            $this->queueFlush();
            $this->commit();
        }
    }

    /**
     * Whether a commit queues the warm-up of what it removed.
     *
     * Never a warm-up in this request without a queue: this runs on `shutdown`, and
     * forty blocking requests there would hold the editor's save for as long as forty
     * renders take.
     */
    private function warmsAfterPurge(): bool
    {
        return $this->config->warmAfterPurge && $this->dispatcher->isAvailable();
    }

    /**
     * Offer a resolved URL list to the project before anything is queued.
     *
     * @param array<string, bool> $urls
     * @return list<string>
     */
    private function filter(array $urls, ?WP_Post $post = null): array
    {
        /** @var list<string> */
        return apply_filters('foehn/page_cache/purge_urls', array_keys($urls), $post);
    }

    /**
     * Queue a filtered URL list, keeping the pagination decision the resolver made.
     *
     * @param list<string> $urls
     * @param array<string, bool> $paginated
     */
    private function queue(array $urls, array $paginated): void
    {
        foreach ($urls as $url) {
            // A URL the filter added is treated as a listing page: over-purging costs
            // one render, under-purging serves the wrong page until the TTL expires.
            $this->target($url, $paginated[$url] ?? true);
        }
    }

    /**
     * Full-flush the cache when an option the whole site renders from changed.
     *
     * The settings a theme declares count as such options: a phone number or a
     * social link is in the header or the footer of every page.
     */
    private function onUpdatedOption(string $option): void
    {
        if (!in_array($option, self::FLUSHING_OPTIONS, true) && !Settings::has($option)) {
            return;
        }

        $this->queueFlush();
    }

    /**
     * ACF options pages are site-wide by definition: a header link, a footer address.
     */
    private function onAcfSave(int|string $postId): void
    {
        if (!is_string($postId) || !str_starts_with($postId, 'options')) {
            return;
        }

        $this->queueFlush();
    }

    /**
     * Queue the post a comment belongs to, whichever hook handed the comment over.
     */
    private function purgeCommentPost(object $comment): void
    {
        $postId = $comment->comment_post_ID ?? null;

        if ($postId === null) {
            return;
        }

        $this->purgePost((int) $postId);
    }

    /**
     * Queue a URL, unless an import has already made a flush the cheaper answer.
     */
    private function target(?string $url, bool $paginated = true): void
    {
        if (!$this->config->enabled) {
            return;
        }

        if ($this->isPaused()) {
            $this->changed = $this->changed || $url !== null && $url !== '';

            return;
        }

        // An import purges once per post, thousands of times. One flush is cheaper than
        // the recursive deletes, and correct for the same reason.
        if (defined('WP_IMPORTING') && (bool) constant('WP_IMPORTING')) {
            $this->queueFlush();

            return;
        }

        if ($this->flushQueued || $url === null || $url === '') {
            return;
        }

        $this->targets[$url] = ($this->targets[$url] ?? false) || $paginated;
    }

    /**
     * A comment, or null when the id resolves to nothing.
     */
    private static function resolveComment(int $commentId): ?object
    {
        // `get_comment()`'s stubbed return type is an intersection of two conditional
        // types, which the analyser reduces to `never`. Taken as mixed and narrowed
        // here, which is what the runtime does anyway.
        /** @var mixed $comment */
        $comment = get_comment($commentId, 'OBJECT');

        return is_object($comment) ? $comment : null;
    }

    /**
     * A post, from whichever of the three shapes a WordPress hook passes.
     */
    private static function resolvePost(int|string|WP_Post $post): ?WP_Post
    {
        if ($post instanceof WP_Post) {
            return $post;
        }

        $resolved = get_post((int) $post);

        return $resolved instanceof WP_Post ? $resolved : null;
    }
}
