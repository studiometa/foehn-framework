<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\PageCacheConfig;

/**
 * Static page cache.
 *
 * A portfolio is the case the page cache is made for: the pages change when a series
 * is published and not otherwise, and every visitor gets the same HTML.
 *
 * Disk storage: the demo is one server on Forge, which is where disk is the faster
 * choice. `examples/page-cache.production.config.php` shows bucket storage, for a site
 * on more than one instance, and tests/smoke/page-cache-bucket.sh runs it.
 *
 * Configured and allowed in production only, which is the pair a project wants by
 * default — the feature is ready, and editing a Twig template locally still shows up
 * on the next reload rather than in eight hours. To watch it work here, add an
 * `app/page-cache.local.config.php` with `environments: ['local']`; the
 * environment's own file wins over this one. A purge fires on content changes, not
 * on template edits, so `wp foehn cache:clear` is the companion to that.
 *
 * Nonce caveat: a nonce frozen into a cached page expires with its 12–24 h window,
 * and a form submitted after that fails until the page is re-rendered. The filter
 * form on the projects archive carries no nonce — it is a GET form reading public
 * taxonomy terms, which is the whole reason it can be cached. A form that posts
 * something excludes its page. See docs/guide/page-cache.md.
 *
 * Every argument the filter form emits is keyed, so a filtered archive is a cached
 * archive rather than a bypass. Both spellings a browser can produce reach the same
 * file: `?project_category[]=corridors&project_category[]=osaka` from the checkbox
 * group, and `?project_category=corridors,osaka` from a hand-written link. Naming them
 * here is a separate step from the template that emits them, and it has to be: an
 * argument this file does not name is one the cache never stores, which looks like a
 * slow page rather than an error.
 *
 * `foehn_sections` is the exception, and not one to add below. The form and the
 * pagination fetch section URLs, and the framework keys that parameter itself against
 * its own grammar — see `PageCacheConfig::RESERVED_QUERY_ARGS`. So a filtered fragment
 * comes off a file exactly like a filtered page, and neither a theme that forgot it nor
 * one that widened it can change that.
 */
return new PageCacheConfig(
    enabled: true,
    ttl: 8 * HOUR_IN_SECONDS,
    environments: ['production'],
    // A browser may keep a page for a minute, so a visitor who clicks back and forth
    // asks nothing of the server. A purge then reaches a browser a minute late at most.
    // Without it, a hit says `public, max-age=0, must-revalidate`.
    cacheControl: 'public, max-age=60',
    // The headers SecurityHeaders sends from PHP. A page that nginx serves from the
    // cache never reaches PHP, so without these a hit would not have them. Not
    // X-Content-Type-Options: the snippet sends it on every hit, and refuses it here.
    responseHeaders: [
        'X-Frame-Options' => 'SAMEORIGIN',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=()',
    ],
    // A purge queues the warm-up of the pages it removed, through Action Scheduler, so
    // the first visitor after an edit gets a stored page. A full flush warms the
    // sitemap: every URL in it, and the home page.
    warmAfterPurge: true,
    // The author archive is in the core sitemap, and nobody visits it. Traffic fills
    // it if somebody does.
    warmExclude: ['/author/'],
    cacheQueryArgs: [
        // Term slugs, one or several. The pattern is the floor the cache imposes on a
        // value that becomes part of a filename; a slug outside it bypasses.
        'project_category' => '^[a-z0-9-]+(?:,[a-z0-9-]+)*$',
        // The two orders the form offers, and nothing else — `?orderby=rand` would be
        // a different page for every visitor and is not one of them.
        'orderby' => ['date', 'title'],
        // Lowercase only, though WordPress reads either case. `desc` and `DESC` are the
        // same page, and keying both would store it twice.
        'order' => ['asc', 'desc'],
        // The same three values `query-filters.config.php` allows. Named twice, in two
        // files that do not read each other — a keyed argument the filter would reject
        // is a stored file nobody can reach, and a filter the cache does not know is a
        // bypass nobody notices.
        'posts_per_page' => [3, 6, 12],
        // The venue locator. Text, view and facets are keyed, so an unpositioned search
        // is a cached page and a cached section response. `near`, `radius` and `bbox`
        // are left out on purpose: a positioned request is a bypass. The form never
        // submits them empty, so they never turn an unpositioned search into a bypass.
        // One word. A text with a space or an accent is outside the characters the
        // cache writes to a filename, so it is a bypass whatever this pattern says.
        'q' => '^[A-Za-z0-9-]{1,100}$',
        'view' => ['list', 'map'],
        'place_type' => '^[a-z0-9-]+(?:,[a-z0-9-]+)*$',
        'venue_region' => '^[a-z0-9-]+(?:,[a-z0-9-]+)*$',
    ],
);
