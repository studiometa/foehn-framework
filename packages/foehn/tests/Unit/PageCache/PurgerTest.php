<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\PageCacheConfig;
use Studiometa\Foehn\PageCache\CacheKey;
use Studiometa\Foehn\PageCache\Invalidator;
use Studiometa\Foehn\PageCache\Purger;
use Studiometa\Foehn\PageCache\Store;
use Studiometa\Foehn\PageCache\WarmSitemap;
use Studiometa\Foehn\PageCache\WarmUrl;

describe('Purger: what a post invalidates', function () {
    beforeEach(function () {
        wp_stub_reset();
        $this->root = sys_get_temp_dir() . '/foehn-tests/purger-' . uniqid('', true);
        $this->config = new PageCacheConfig(enabled: true, path: $this->root);
        $this->store = new Store($this->config);
        $this->invalidator = new Invalidator($this->config, $this->store, pageCacheJobs());
        $this->purger = new Purger($this->config, $this->invalidator, pageCacheWarmer($this->config), pageCacheJobs());
    });

    it('takes the post, the front page, the author archive and the month', function () {
        $this->purger->purgePost(pageCachePost(12)->ID);

        expect($this->purger->targets())->toBe([
            'http://example.com/',
            'http://example.com/2026/08/',
            'http://example.com/author/7/',
            'http://example.com/hello-world/',
        ]);
    });

    it('takes the month archive the post appears in', function () {
        $post = pageCachePost(12);
        $post->post_date = '2024-03-07 10:00:00';

        $this->purger->purgePost($post->ID);

        expect($this->purger->targets())->toContain('http://example.com/2024/03/');
    });

    it('takes the translations of the post, and the home page of their languages', function () {
        $GLOBALS['pll_stub_languages'] = ['en' => 'English', 'fr' => 'Français'];
        $GLOBALS['pll_stub_post_translations'][12] = ['en' => 12, 'fr' => 13];
        $GLOBALS['wp_stub_permalinks'][13] = 'http://example.com/fr/bonjour/';

        $this->purger->purgePost(pageCachePost(12)->ID);

        expect($this->purger->targets())->toContain('http://example.com/fr/bonjour/', 'http://example.com/fr/');
    });

    it('takes the translations of the post with WPML, and the home page of their languages', function () {
        wpml_stub_install();
        $GLOBALS['wpml_stub_languages'] = ['en' => 'English', 'fr' => 'Français', 'de' => 'Deutsch'];
        $GLOBALS['wpml_stub_post_translations'][12] = ['en' => 12, 'fr' => 13, 'de' => 14];
        $GLOBALS['wp_stub_options']['home'] = 'http://example.com';
        $GLOBALS['wp_stub_permalinks'][13] = 'http://example.com/fr/bonjour/';
        $GLOBALS['wp_stub_permalinks'][14] = 'http://example.com/de/hallo/';

        $this->purger->purgePost(pageCachePost(12)->ID);

        expect($this->purger->targets())
            ->toContain(
                'http://example.com/fr/bonjour/',
                'http://example.com/fr/',
                'http://example.com/de/hallo/',
                'http://example.com/de/',
            );

        // The URL of each translation is read in its language: WPML gives the post of
        // the current language for the id of a translation.
        $switches = array_values(array_filter(
            $GLOBALS['wp_stub_calls'],
            static fn(array $call): bool => (
                $call['function'] === 'do_action'
                && $call['args']['hook'] === 'wpml_switch_language'
            ),
        ));
        expect(array_map(static fn(array $call): mixed => $call['args']['args'][0], $switches))->toBe([
            'fr',
            null,
            'de',
            null,
        ]);
    });

    it('takes the home page of the language of a post that is unpublished', function () {
        $GLOBALS['pll_stub_languages'] = ['en' => 'English', 'fr' => 'Français'];
        $GLOBALS['pll_stub_post_translations'][12] = ['en' => 12, 'fr' => 13];
        $GLOBALS['pll_stub_post_translations'][13] = ['en' => 12, 'fr' => 13];
        $post = pageCachePost(13, 'post', 'bonjour');
        $post->post_status = 'draft';

        $this->purger->purgePost($post->ID);

        expect($this->purger->targets())->toContain('http://example.com/fr/');
    });

    it('takes the post type archive when the type has one', function () {
        $GLOBALS['wp_stub_archive_links']['product'] = 'http://example.com/products/';

        $this->purger->purgePost(pageCachePost(12, 'product', 'a-product')->ID);

        expect($this->purger->targets())->toContain('http://example.com/products/');
    });

    it('takes the posts page when the front page is static', function () {
        $GLOBALS['wp_stub_options']['show_on_front'] = 'page';
        $GLOBALS['wp_stub_options']['page_for_posts'] = 41;
        $GLOBALS['wp_stub_permalinks'][41] = 'http://example.com/journal/';

        $this->purger->purgePost(pageCachePost(12)->ID);

        expect($this->purger->targets())->toContain('http://example.com/journal/');
    });

    it('takes every term archive the post belongs to', function () {
        $GLOBALS['wp_stub_object_taxonomies']['post'] = ['category', 'post_tag'];
        $GLOBALS['wp_stub_post_terms'][12] = [
            'category' => [pageCacheTerm(1, 'news', 'category')],
            'post_tag' => [pageCacheTerm(2, 'php', 'post_tag'), pageCacheTerm(3, 'wordpress', 'post_tag')],
        ];

        $this->purger->purgePost(pageCachePost(12)->ID);

        expect($this->purger->targets())
            ->toContain('http://example.com/category/news/')
            ->toContain('http://example.com/post_tag/php/')
            ->toContain('http://example.com/post_tag/wordpress/');
    });

    it('takes the ancestors, which list the page that changed', function () {
        $GLOBALS['wp_stub_post_ancestors'][12] = [4, 2];
        $GLOBALS['wp_stub_permalinks'][4] = 'http://example.com/services/';
        $GLOBALS['wp_stub_permalinks'][2] = 'http://example.com/';

        $this->purger->purgePost(pageCachePost(12, 'page', 'consulting')->ID);

        expect($this->purger->targets())->toContain('http://example.com/services/');
    });

    it('takes both neighbours, whose previous/next links now point elsewhere', function () {
        $GLOBALS['wp_stub_adjacent_posts'][12] = [
            'previous' => pageCachePost(11, 'post', 'older'),
            'next' => pageCachePost(13, 'post', 'newer'),
        ];

        $this->purger->purgePost(pageCachePost(12)->ID);

        expect($this->purger->targets())
            ->toContain('http://example.com/older/')
            ->toContain('http://example.com/newer/');
    });

    it('lets a project add a page only it knows goes stale', function () {
        add_filter('foehn/page_cache/purge_urls', static fn(array $urls): array => [
            ...$urls,
            'http://example.com/sitemap-page/',
        ]);

        $this->purger->purgePost(pageCachePost(12)->ID);

        expect($this->purger->targets())->toContain('http://example.com/sitemap-page/');
    });

    it('lets a project drop a target it knows is safe', function () {
        add_filter('foehn/page_cache/purge_urls', static fn(array $urls): array => array_values(array_filter(
            $urls,
            static fn(string $url): bool => $url !== 'http://example.com/',
        )));

        $this->purger->purgePost(pageCachePost(12)->ID);

        expect($this->purger->targets())->not->toContain('http://example.com/');
    });

    it('flushes rather than walking a long tail of terms', function () {
        // Past fifty terms, enumerating the archives costs more than rebuilding the
        // whole cache does, and the result is the same either way.
        $terms = [];

        for ($i = 1; $i <= 60; $i++) {
            $terms[] = pageCacheTerm($i, 'tag-' . $i, 'post_tag');
        }

        $GLOBALS['wp_stub_object_taxonomies']['post'] = ['post_tag'];
        $GLOBALS['wp_stub_post_terms'][12] = ['post_tag' => $terms];

        $this->purger->purgePost(pageCachePost(12)->ID);

        expect($this->purger->isFlushQueued())->toBeTrue();
        expect($this->purger->targets())->toBe([]);
    });

    it('ignores a post type that never had a URL', function (string $type) {
        $this->purger->purgePost(pageCachePost(12, $type)->ID);

        expect($this->purger->targets())->toBe([]);
    })->with([['revision'], ['nav_menu_item'], ['wp_template'], ['wp_block']]);

    it('ignores an auto-draft, which no visitor has seen', function () {
        $post = pageCachePost(12);
        $post->post_status = 'auto-draft';

        $this->purger->purgePost($post->ID);

        expect($this->purger->targets())->toBe([]);
    });

    it('ignores a post id nothing answers to', function () {
        $this->purger->purgePost(999);

        expect($this->purger->targets())->toBe([]);
    });
});

describe('Purger: batching', function () {
    beforeEach(function () {
        wp_stub_reset();
        $this->root = sys_get_temp_dir() . '/foehn-tests/purger-' . uniqid('', true);
        $this->config = new PageCacheConfig(enabled: true, path: $this->root);
        $this->store = new Store($this->config);
        $this->invalidator = new Invalidator($this->config, $this->store, pageCacheJobs());
        $this->purger = new Purger($this->config, $this->invalidator, pageCacheWarmer($this->config), pageCacheJobs());
    });

    afterEach(function () {
        removeTestDirectory($this->root);
    });

    it('collects a target once however often it is queued', function () {
        // A bulk edit queues the front page forty times. It is deleted once.
        for ($i = 1; $i <= 5; $i++) {
            $this->purger->purgePost(pageCachePost($i, 'post', 'post-' . $i)->ID);
        }

        expect(array_count_values($this->purger->targets())['http://example.com/'] ?? 0)->toBe(1);
    });

    it('deletes nothing until the request ends', function () {
        $this->store->put(CacheKey::create('example.com', '/hello-world/'), '<html>hi</html>');

        $this->purger->purgePost(pageCachePost(12)->ID);

        expect($this->store->has(CacheKey::create('example.com', '/hello-world/')))->toBeTrue();

        $this->purger->commit();

        expect($this->store->has(CacheKey::create('example.com', '/hello-world/')))->toBeFalse();
    });

    it('takes an archive pagination with the archive it queued', function () {
        $this->store->put(CacheKey::create('example.com', '/'), '<html>home</html>');
        $this->store->put(CacheKey::create('example.com', '/page/2/'), '<html>home 2</html>');

        $this->purger->purgePost(pageCachePost(12)->ID);
        $this->purger->commit();

        expect($this->store->has(CacheKey::create('example.com', '/page/2/')))->toBeFalse();
    });

    it('leaves a single post pagination alone, which is a different page', function () {
        // `<!--nextpage-->` paginates a post at /hello-world/2/, not under page/.
        $this->store->put(CacheKey::create('example.com', '/hello-world/2/'), '<html>part 2</html>');

        $this->purger->purgePost(pageCachePost(12)->ID);
        $this->purger->commit();

        expect($this->store->has(CacheKey::create('example.com', '/hello-world/2/')))->toBeTrue();
    });

    it('empties the whole cache when a flush is queued', function () {
        $this->store->put(CacheKey::create('example.com', '/one/'), '<html>one</html>');
        $this->store->put(CacheKey::create('example.com', '/two/'), '<html>two</html>');

        $this->purger->queueFlush();
        $this->purger->commit();

        expect($this->store->stats()['files'])->toBe(0);
    });

    it('drops the targets it had queued when a flush supersedes them', function () {
        $this->purger->purgePost(pageCachePost(12)->ID);
        $this->purger->queueFlush();

        expect($this->purger->targets())->toBe([]);
        expect($this->purger->isFlushQueued())->toBeTrue();
    });

    it('flushes when a site option or a declared setting changes, and not for another option', function () {
        \Studiometa\Foehn\Settings\Settings::clear();
        \Studiometa\Foehn\Settings\Settings::declare(['theme_phone' => \Studiometa\Foehn\Settings\Setting::string()]);
        $this->purger->register();

        $onUpdatedOption = array_values(array_filter(
            wp_stub_get_calls('add_action'),
            static fn(array $call): bool => $call['args']['hook'] === 'updated_option',
        ))[0]['args']['callback'];

        $onUpdatedOption('some_plugin_state');
        expect($this->purger->isFlushQueued())->toBeFalse();

        // A phone number or a social link is in the header or the footer of every page.
        $onUpdatedOption('theme_phone');
        expect($this->purger->isFlushQueued())->toBeTrue();

        \Studiometa\Foehn\Settings\Settings::clear();
    });

    it('queues nothing more once a flush is queued', function () {
        $this->purger->queueFlush();
        $this->purger->purgePost(pageCachePost(12)->ID);

        expect($this->purger->targets())->toBe([]);
    });

    it('can commit twice without acting twice', function () {
        // `shutdown` can fire more than once in a WP-CLI process, and the second run
        // must not walk directories the first one removed.
        $this->store->put(CacheKey::create('example.com', '/hello-world/'), '<html>hi</html>');

        $this->purger->purgePost(pageCachePost(12)->ID);
        $this->purger->commit();
        $this->purger->commit();

        expect($this->purger->targets())->toBe([]);
    });

    it('flushes instead of purging during an import', function () {
        // An import purges once per post, thousands of times. One flush is cheaper,
        // and correct for the same reason.
        //
        // In a separate process, because WP_IMPORTING is a constant: defining it here
        // would leave every later test in this run behaving as if an import were
        // running, which is exactly the kind of green nobody should trust.
        $script = <<<'PHP'
            require %s;
            define('WP_IMPORTING', true);
            $config = new Studiometa\Foehn\Config\PageCacheConfig(enabled: true, path: sys_get_temp_dir() . '/foehn-import');
            $store = new Studiometa\Foehn\PageCache\Store($config);
            $jobs = new Studiometa\Foehn\Jobs\ActionSchedulerJobDispatcher(new Studiometa\Foehn\Jobs\JobRegistry());
            $invalidator = new Studiometa\Foehn\PageCache\Invalidator($config, $store, $jobs);
            $warmer = new Studiometa\Foehn\PageCache\Warmer($config, new Studiometa\Foehn\PageCache\Bypass($config));
            $purger = new Studiometa\Foehn\PageCache\Purger($config, $invalidator, $warmer, $jobs);
            $post = new WP_Post();
            $post->ID = 12;
            $GLOBALS['wp_stub_posts'][12] = $post;
            $purger->purgePost(12);
            echo $purger->isFlushQueued() ? 'flush' : implode(',', $purger->targets());
            PHP;

        $output = [];
        $status = 0;
        exec(
            'php -r '
            . escapeshellarg(sprintf($script, var_export(dirname(__DIR__, 2) . '/bootstrap.php', true)))
            . ' 2>&1',
            $output,
            $status,
        );

        expect($status)->toBe(0, implode("\n", $output));
        expect($output[0] ?? '')->toBe('flush');
    });

    it('does nothing at all while the cache is off', function () {
        $config = new PageCacheConfig(enabled: false, path: $this->root);
        $purger = pageCachePurger($config);

        $purger->purgePost(pageCachePost(12)->ID);

        expect($purger->targets())->toBe([]);
    });
});

describe('Purger: terms and comments', function () {
    beforeEach(function () {
        wp_stub_reset();
        $this->root = sys_get_temp_dir() . '/foehn-tests/purger-' . uniqid('', true);
        $this->config = new PageCacheConfig(enabled: true, path: $this->root);
        $this->purger = pageCachePurger($this->config);
    });

    it('takes a term archive and the front page when a term is edited', function () {
        $this->purger->purgeTerm(pageCacheTerm(4, 'news', 'category'), 4, 'category');

        expect($this->purger->targets())->toBe(['http://example.com/', 'http://example.com/category/news/']);
    });

    it('builds a deleted term URL from the object the hook hands over', function () {
        // `delete_term` fires after the row is gone, so a term id resolves to nothing.
        // Its fourth argument is the only thing left that knows the slug.
        $this->purger->purgeTerm(4, 9, 'category', pageCacheTerm(4, 'gone', 'category'));

        expect($this->purger->targets())->toContain('http://example.com/category/gone/');
    });

    it('takes the post a comment was left on', function () {
        pageCachePost(12);
        $GLOBALS['wp_stub_comments'][3] = (object) ['comment_post_ID' => 12];

        $this->purger->purgeComment(3);

        expect($this->purger->targets())->toContain('http://example.com/hello-world/');
    });

    it('takes the post when a comment leaves moderation', function () {
        pageCachePost(12);

        $this->purger->purgeCommentTransition('approved', 'hold', (object) ['comment_post_ID' => 12]);

        expect($this->purger->targets())->toContain('http://example.com/hello-world/');
    });

    it('ignores a comment transition that changed nothing', function () {
        pageCachePost(12);

        $this->purger->purgeCommentTransition('approved', 'approved', (object) ['comment_post_ID' => 12]);

        expect($this->purger->targets())->toBe([]);
    });
});

describe('Purger: warming after a purge', function () {
    beforeEach(function () {
        wp_stub_reset();
        $this->root = sys_get_temp_dir() . '/foehn-tests/purger-' . uniqid('', true);
        $this->config = new PageCacheConfig(enabled: true, path: $this->root, warmAfterPurge: true);
        $this->jobs = pageCacheJobs();
        $this->purger = pageCachePurger($this->config, $this->jobs);
    });

    it('queues one WarmUrl job for each purged URL, once the purge has run', function () {
        $store = new Store($this->config);
        $key = CacheKey::create('example.com', '/hello-world/');
        $store->put($key, pageCacheBody());

        $this->purger->purgePost(pageCachePost(12)->ID);

        expect($this->jobs->jobs)->toBe([]);

        $this->purger->commit();

        expect($store->get($key))->toBeNull();
        expect($this->jobs->jobs)->toEqual([
            new WarmUrl('http://example.com/hello-world/'),
            new WarmUrl('http://example.com/'),
            new WarmUrl('http://example.com/author/7/'),
            new WarmUrl('http://example.com/2026/08/'),
        ]);
    });

    it('queues each URL once, however many saves purged it', function () {
        $this->purger->purgePost(pageCachePost(12)->ID);
        $this->purger->purgePost(pageCachePost(13, 'post', 'another')->ID);
        $this->purger->commit();

        $urls = array_map(static fn(WarmUrl $job): string => $job->url, $this->jobs->jobs);

        expect($urls)->toBe(array_values(array_unique($urls)));
        expect($urls)->toContain('http://example.com/another/');
    });

    it('queues one sitemap warm-up after a full flush, and no URL of its own', function () {
        $this->purger->purgePost(pageCachePost(12)->ID);
        $this->purger->queueFlush();
        $this->purger->commit();

        expect($this->jobs->jobs)->toEqual([new WarmSitemap()]);
    });

    it('queues no URL that matches warmExclude', function () {
        $config = new PageCacheConfig(
            enabled: true,
            path: $this->root,
            warmAfterPurge: true,
            warmExclude: [
                '/author/',
                '/\\d{4}/',
            ],
        );
        $purger = pageCachePurger($config, $this->jobs);

        $purger->purgePost(pageCachePost(12)->ID);
        $purger->commit();

        expect($this->jobs->jobs)->toEqual([
            new WarmUrl('http://example.com/hello-world/'),
            new WarmUrl('http://example.com/'),
        ]);
    });

    it('queues nothing while warmAfterPurge is off', function () {
        $purger = pageCachePurger(new PageCacheConfig(enabled: true, path: $this->root), $this->jobs);

        $purger->purgePost(pageCachePost(12)->ID);
        $purger->commit();
        $purger->queueFlush();
        $purger->commit();

        expect($this->jobs->jobs)->toBe([]);
    });

    it('warms nothing in the request when there is no queue', function () {
        // On `shutdown`, forty blocking requests would hold the editor's save.
        $jobs = pageCacheJobs(available: false);
        $purger = pageCachePurger($this->config, $jobs);

        $purger->purgePost(pageCachePost(12)->ID);
        $purger->commit();

        expect($jobs->jobs)->toBe([]);
        expect(wp_stub_get_calls('wp_remote_get'))->toBe([]);
    });

    it('queues nothing on a second commit', function () {
        $this->purger->purgePost(pageCachePost(12)->ID);
        $this->purger->commit();
        $count = count($this->jobs->jobs);
        $this->purger->commit();

        expect($this->jobs->jobs)->toHaveCount($count);
    });
});

/**
 * The registration of a hook: its callback and its number of arguments.
 */
function purgerHook(string $hook): array
{
    return array_values(array_filter(
        array_column(wp_stub_get_calls('add_action'), 'args'),
        static fn(array $call): bool => $call['hook'] === $hook,
    ))[0];
}

describe('Purger: pausing during bulk writes', function () {
    beforeEach(function () {
        wp_stub_reset();
        $this->root = sys_get_temp_dir() . '/foehn-tests/purger-' . uniqid('', true);
        $this->config = new PageCacheConfig(enabled: true, path: $this->root);
        $this->store = new Store($this->config);
        $this->jobs = pageCacheJobs();
        $this->purger = pageCachePurger($this->config, $this->jobs);
        $this->key = CacheKey::create('example.com', '/elsewhere/');
        $this->store->put($this->key, pageCacheBody());
    });

    it('records a post change, and queues nothing while paused', function () {
        $this->purger->pause(function (): void {
            $this->purger->purgePost(pageCachePost(12)->ID);

            expect($this->purger->isPaused())->toBeTrue();
            expect($this->purger->targets())->toBe([]);
            expect($this->purger->isFlushQueued())->toBeFalse();
            expect($this->store->get($this->key))->not->toBeNull();
        });

        expect($this->purger->isPaused())->toBeFalse();
    });

    it('empties the whole cache once after the callback, when something changed', function () {
        $changed = $this->purger->pause(function (): void {
            $this->purger->purgePost(pageCachePost(12)->ID);
            $this->purger->purgePost(pageCachePost(13, 'post', 'another')->ID);
        });

        expect($changed)->toBeTrue();
        expect($this->store->get($this->key))->toBeNull();
        expect($this->purger->isFlushQueued())->toBeFalse();
    });

    it('empties nothing when nothing changed', function () {
        $changed = $this->purger->pause(static function (): void {});

        expect($changed)->toBeFalse();
        expect($this->store->get($this->key))->not->toBeNull();
    });

    it('records a term change, a flush and the flushing options', function (string $hook, array $args) {
        \Studiometa\Foehn\Settings\Settings::clear();
        $this->purger->register();
        $callback = purgerHook($hook)['callback'];

        $changed = $this->purger->pause(static function () use ($callback, $args): void {
            $callback(...$args);
        }, commit: false);

        expect($changed)->toBeTrue();
        expect($this->purger->isFlushQueued())->toBeFalse();
        expect($this->purger->targets())->toBe([]);
    })->with([
        'edited_term' => ['edited_term', [3, 3, 'category']],
        'foehn/page_cache/flush' => ['foehn/page_cache/flush', []],
        'updated_option' => ['updated_option', ['blogname']],
        'acf/save_post' => ['acf/save_post', ['options']],
    ]);

    it('records the flush of a post with a long tail of terms', function () {
        $GLOBALS['wp_stub_object_taxonomies']['post'] = ['post_tag'];
        $GLOBALS['wp_stub_post_terms'][12] = [
            'post_tag' => array_map(static fn(int $i) => pageCacheTerm($i, "tag-{$i}", 'post_tag'), range(1, 60)),
        ];

        $changed = $this->purger->pause(function (): void {
            $this->purger->purgePost(pageCachePost(12)->ID);
        }, commit: false);

        expect($changed)->toBeTrue();
        expect($this->purger->isFlushQueued())->toBeFalse();
    });

    it('records, and empties nothing, without a commit', function () {
        $changed = $this->purger->pause(function (): void {
            $this->purger->purgePost(pageCachePost(12)->ID);
        }, commit: false);

        expect($changed)->toBeTrue();
        expect($this->store->get($this->key))->not->toBeNull();

        // The next request starts with nothing recorded.
        $this->purger->commit();
        expect($this->store->get($this->key))->not->toBeNull();
    });

    it('empties the cache and throws again when the callback throws', function () {
        expect(fn() => $this->purger->pause(function (): void {
            $this->purger->purgePost(pageCachePost(12)->ID);

            throw new RuntimeException('import failed');
        }))
            ->toThrow(RuntimeException::class, 'import failed');

        expect($this->purger->isPaused())->toBeFalse();
        expect($this->store->get($this->key))->toBeNull();
    });

    it('empties the cache only when the outermost pause ends', function () {
        $inner = null;

        $this->purger->pause(function () use (&$inner): void {
            $inner = $this->purger->pause(function (): void {
                $this->purger->purgePost(pageCachePost(12)->ID);
            });

            expect($this->purger->isPaused())->toBeTrue();
            expect($this->store->get($this->key))->not->toBeNull();
        });

        expect($inner)->toBeTrue();
        expect($this->store->get($this->key))->toBeNull();
    });

    it('tells an inner pause that wrote nothing that nothing changed', function () {
        $this->purger->pause(function (): void {
            $this->purger->purgePost(pageCachePost(12)->ID);

            expect($this->purger->pause(static function (): void {}))->toBeFalse();
        });

        expect($this->store->get($this->key))->toBeNull();
    });

    it('queues one sitemap warm-up after the flush', function () {
        $jobs = pageCacheJobs();
        $purger = pageCachePurger(new PageCacheConfig(enabled: true, path: $this->root, warmAfterPurge: true), $jobs);

        $purger->pause(static function () use ($purger): void {
            $purger->purgePost(pageCachePost(12)->ID);
            $purger->purgePost(pageCachePost(13, 'post', 'another')->ID);
        });

        expect($jobs->jobs)->toEqual([new WarmSitemap()]);
    });

    it('pauses and resumes through actions, with no argument', function () {
        $this->purger->register();
        $pause = purgerHook('foehn/page_cache/pause');
        $resume = purgerHook('foehn/page_cache/resume');

        expect($pause['acceptedArgs'])->toBe(0);
        expect($resume['acceptedArgs'])->toBe(0);

        $pause['callback']();
        $this->purger->purgePost(pageCachePost(12)->ID);

        expect($this->purger->isPaused())->toBeTrue();
        expect($this->store->get($this->key))->not->toBeNull();

        $resume['callback']();

        expect($this->purger->isPaused())->toBeFalse();
        expect($this->store->get($this->key))->toBeNull();
    });

    it('ignores a resume with no pause', function () {
        $this->purger->register();
        purgerHook('foehn/page_cache/resume')['callback']();

        expect($this->purger->isPaused())->toBeFalse();
        expect($this->store->get($this->key))->not->toBeNull();
    });

    it('empties the cache on shutdown when a pause was never resumed', function () {
        $this->purger->register();
        purgerHook('foehn/page_cache/pause')['callback']();
        $this->purger->purgePost(pageCachePost(12)->ID);

        $this->purger->commit();

        expect($this->purger->isPaused())->toBeFalse();
        expect($this->store->get($this->key))->toBeNull();
    });
});
