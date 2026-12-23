# Static Page Cache

Føhn can write the rendered HTML of an anonymous `GET` to a file and let the next request for that URL be served straight from it — by nginx or Apache when the generated server config is installed, and by a WordPress drop-in otherwise. A static hit costs around a millisecond against roughly a hundred for a render, and it is what carries a traffic spike.

::: warning The failure mode is not slowness
The way a page cache goes wrong is by serving the wrong HTML to the wrong visitor: someone else's logged-in header, a dead nonce, yesterday's price. Every rule on this page exists to make that impossible, and the [nonce caveat](#nonces) is a decision you have to make rather than one the framework makes for you.
:::

## Enabling it

The cache is off until you ask for it, and allowed in `production` only by default. Both are deliberate: a cache nobody configured is a bug, and caching on your own machine means a template edit does not show up until something purges the page.

```php
<?php
// app/page-cache.config.php

use Studiometa\Foehn\Config\PageCacheConfig;

return new PageCacheConfig(
    enabled: true,
    ttl: 8 * HOUR_IN_SECONDS,
);
```

Config files can be named for an environment, and the environment's own file wins over the plain one beside it. That is how you enable the cache somewhere without enabling it everywhere:

```php
<?php
// app/page-cache.production.config.php

return new PageCacheConfig(enabled: true, ttl: 8 * HOUR_IN_SECONDS);
```

Every option is listed in the [`PageCacheConfig` reference](/api/page-cache-config).

## How a request is answered

```
                     ┌── nginx ──────────► stored file       ~1 ms, PHP never starts
request ─── which ───┼── Apache ─────────► stored file       ~1 ms, PHP never starts
             reader  └── advanced-cache.php ► stored file    a few ms, WordPress never loads
                          │
                          └── miss or bypass ► WordPress renders, and the response is stored
```

All three readers compute the same filename for the same request, and all three apply the same eligibility rules — because there is one implementation of both, in `Studiometa\Foehn\PageCache\CacheKey` and `Studiometa\Foehn\PageCache\Bypass`, and the server snippets are generated from the loaded configuration rather than written by hand.

Stored pages live under:

```
web/wp-content/cache/foehn/pages/{host}/{path}/index.html
```

The host is in the path because the read side cannot ask WordPress anything, and it is **validated against `WP_HOME` before a file is written** — a cache path built from an unchecked `Host` header is a cache-poisoning primitive.

## Installing the fast path

The drop-in works everywhere with no setup: the installer writes `web/wp-content/advanced-cache.php` and defines `WP_CACHE` on every `composer install`. To skip PHP entirely, generate the server config:

```bash
# Look at it first
wp foehn cache:config --server=nginx

# Write config/nginx/foehn-page-cache.conf
wp foehn cache:config --server=nginx --write
```

Then include the file inside your `server { }` block and reload nginx:

```nginx
server {
    # ... your existing configuration, including a stock `location / { }`
    include /path/to/project/config/nginx/foehn-page-cache.conf;
}
```

It **composes** with what is already there — nothing has to be removed. The generated block is a regex `location`, and nginx tests those before falling back to the longest prefix match, so it wins over a stock `location /` without the two ever colliding. The `.php` exclusion is inside its own pattern, so the include is safe to place anywhere in the block.

### In the runtime image

The [runtime image](/guide/docker-image) generates the nginx rules at each boot, with `wp foehn cache:config --server=nginx`, and installs them for every server block. A project has nothing to commit, and the rules cannot fall behind the configuration. The image generates no rules when:

- a file in `config/nginx/` has `page-cache` in its name and ends with `.conf`, such as `config/nginx/foehn-page-cache.conf`. The project gives its own rules, and two copies of the same `location` stop nginx;
- `FOEHN_PAGE_CACHE_CONFIG=false`. The drop-in then serves the cache;
- WordPress cannot boot, for example when the database is not ready. The drop-in then serves the cache, a few milliseconds slower.

With `LOG_OUTPUT_LEVEL=debug`, the boot prints the generated rules.

### Apache

```bash
wp foehn cache:config --server=apache --write
```

That merges a marker-delimited block into `web/.htaccess`, leaving your own rules and WordPress's permalink block where they are. On a first run it adds the permalink block too: the starter ships no `.htaccess` and `DISALLOW_FILE_MODS` stops WordPress writing one, so installing the cache rules alone would break every URL on the site.

### Keep the rules current

Re-run `cache:config` whenever you change `page-cache*.config.php`, and after a Føhn update that changes what the snippet says. The generated snippets carry a `# policy:` hash of the configuration they bake in and of the generator that wrote them, and `wp foehn cache:status` tells you when an installed one no longer matches either:

```
Read paths:
  ✓ drop-in (advanced-cache.php)
  ! nginx (/srv/example/config/nginx/foehn-page-cache.conf) — generated from a different config or an older release, re-run cache:config
  · apache
```

`cache:status` and the `page-cache-snippet` check of [`wp foehn verify --profile=production`](./verification) read every `*.conf` file in `config/nginx/` and `.ddev/nginx/` of the project, whatever its name. A file is a Føhn snippet when it contains the `# Foehn page cache` comment that the generator writes. So you can commit the snippet under another name, such as `config/nginx/page-cache.conf`: an update that changes the policy then makes `verify` fail until you replace it. Keep the comment block at the top of the file. A snippet outside these two directories, for example in the server configuration, is not checked.

## What is never cached

A request has to pass all of these. When one fails, the response carries the reason (see [debugging](#debugging)).

| Class    | Rule                                                                                                                                                                                                                                                          |
| -------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Request  | method is `GET`; no `$_POST`; `Host` matches `WP_HOME`; the path validates; every query arg is ignored or a valid non-repeated keyed arg; none of `bypassCookies`; not under `excludedPaths`; no `.maintenance` file; not WP-CLI, REST, AJAX, cron or XML-RPC |
| Context  | not admin, feed, trackback, robots, embed, preview, customizer preview or search; nobody logged in; no password-protected post; `DONOTCACHEPAGE` undefined                                                                                                    |
| Response | status 200 (or 404 with `cacheNotFound`); `Content-Type` is `text/html`; no `Location` header                                                                                                                                                                 |
| Body     | at least 255 bytes; ends with `</html>`, so a render that died mid-template is never frozen; contains none of `excludeWhenBodyContains`                                                                                                                       |

A [section response](/guide/section-rendering) is a fragment rather than a document, so the body rule reads differently for it: no minimum length, and it has to end with the `</div>` every section is wrapped in. Everything else on this list applies to it unchanged.

### Query strings

Every argument in a request falls into exactly one of three classes.

**Ignored** — `ignoredQueryArgs`, the `utm_*` family, `gclid`, `fbclid`, `mc_cid` and friends. Dropped before the filename is computed, so a link out of a newsletter hits the same file as a bare URL.

**Keyed** — `cacheQueryArgs`, empty by default. These change which page is being asked for, so they go **into** the filename rather than being dropped:

```php
// app/page-cache.config.php
return new PageCacheConfig(
    enabled: true,
    cacheQueryArgs: ['page' => '^[0-9]{1,6}$', 'lang' => '^[a-z]{2}$'],
);
```

```
?page=2&lang=fr   ─┐
                   ├─→  …/index__lang=fr&page=2&.html
?lang=fr&page=2   ─┘
```

Request order does not matter, and that is the interesting part: no reader sorts the query string. The configuration sorts `cacheQueryArgs` by name, then every reader asks for each value in that normalized order. nginx can do this because `$arg_page` does not care where `page` appeared, so both spellings of a URL land on one file. The order used in the configuration file has no effect.

Each name carries the pattern its value must match, because the value becomes part of a filename — a list without patterns gets `^[A-Za-z0-9_.,\-]{1,64}$`. A value your pattern rejects is a bypass, never a guess: `?page=abc` goes to PHP rather than quietly serving page one. Your pattern can only narrow the characters a filename may hold, never widen them.

A name may hold a hyphen — a taxonomy registered as `product-type` has a query var spelled that way. nginx cannot hold one in a variable name, so the snippet spells it `$foehn_val_product_type` and reads the value out of the query string instead of through `$arg_`. That makes `a-b` and `a_b` one variable: name both, and neither is keyed.

Two more rules keep the readers honest. `?page=` counts as no query at all, and a **repeated bare name** bypasses — nginx reads the first `page=` and PHP the last, so `?page=1&page=2` has no answer both would give.

### Filters with more than one value

A filter has two spellings, and nginx serves both out of one file:

```
?genre=rock,jazz            ─┐
                             ├─→  …/index__genre=rock,jazz&.html
?genre[]=rock&genre[]=jazz  ─┘
```

The comma form is what [the query filters](/guide/query-filters) emit, and `$arg_genre` reads it like any other value. The bracketed form is what a checkbox group posts, and nginx has no variable for it — a variable name may not hold brackets. So the generated snippet reads the members out of `$args` one regex capture at a time and joins them with commas in request order, which is exactly the join PHP performs. `genre%5B%5D=` is read the same way: a form encoder may write either spelling, and neither reader decodes a name.

nginx has no loop, so its join is unrolled to a fixed number of members and it cannot skip one. Whatever it cannot join **exactly** as PHP would, it declines: the request goes to PHP, and the drop-in serves the same file a couple of milliseconds later. A decline is a slower page; a wrong key is one visitor being handed another's page — so the safe direction is never in doubt.

| Query string                                                                             | Served by        |
| ---------------------------------------------------------------------------------------- | ---------------- |
| `?genre[]=rock&genre[]=jazz` — up to five members, in any order, other args between them | nginx            |
| `?genre%5B%5D=rock&genre%5B%5D=jazz`                                                     | nginx            |
| six members or more                                                                      | the drop-in      |
| an empty member — `?genre[]=&genre[]=rock`                                               | the drop-in      |
| a member holding a comma — `?genre[]=rock,jazz`                                          | nobody: a bypass |
| both spellings at once — `?genre=rock&genre[]=jazz`, `?genre&genre[]=rock`               | nobody: a bypass |
| a bracketed name you did not key — `?foo[]=bar`, `?utm_source[]=x`                       | nobody: a bypass |

Five is the bound the framework already puts on a comma list — a section request carries at most five names — and each member costs one more regex pass over the query string on every request. A facet with more boxes ticked than that is still cached, just not on the fast path.

Three consequences worth knowing:

- **The members are joined in request order and never sorted**, so `?genre[]=jazz&genre[]=rock` is a second file holding the same HTML. Sorting is the obvious fix and the wrong one: nginx cannot sort, so a sorted key is one only PHP could compute, and the two readers would part company on the first URL that arrived unsorted. A form emits its checkboxes in document order, so in practice one spelling occurs.
- **A member may not contain a comma.** `?genre[]=rock,jazz` asks for one term whose slug has a comma in it; `?genre=rock,jazz` asks for two terms. Joining the first would key it where the second lives, so both readers bypass instead — nginx with a guard derived from the same character class PHP checks, so the two cannot drift apart.
- **The comma stays a comma, and Føhn has to insist on that.** WordPress rebuilds the query string of a paginated URL with its values encoded, so `/archive/page/2/?genre=rock,jazz` is answered with a 301 to `?genre=rock%2Cjazz` — and nginx cannot read an encoded value (see [encoded values](#encoded-values)), so every page after the first would come from PHP, never from nginx. So `PageCache\CanonicalRedirect` cancels a canonical redirect whose only change is that encoding, and keeps the literal comma in one that does something else. It is registered in every environment, because the URLs are the same in every environment.

### Encoded values

A browser can encode a value: `URLSearchParams`, which the `Fetch` component of `@studiometa/ui` uses for its `params`, writes each comma as `%2C`. WordPress reads `?genre=rock%2Cjazz` and `?genre=rock,jazz` as the same request, so the page cache keys them to the same file:

```
?genre=rock,jazz      ─┐
                       ├─→  …/index__genre=rock,jazz&.html
?genre=rock%2Cjazz    ─┘
```

nginx cannot decode a value, so the two spellings take different readers:

| Query string                         | Served by   |
| ------------------------------------ | ----------- |
| `?genre=rock,jazz`                   | nginx       |
| `?genre=rock%2Cjazz`                 | the drop-in |
| `?foehn_sections=list%2Ccount`       | the drop-in |
| `?genre[]=rock%2Cjazz`               | a bypass    |
| `?genre=rock+jazz`, `?genre=rock%2B` | a bypass    |
| `?%67enre=rock`                      | a bypass    |

This is the model of WP Rocket. PHP decodes each value once with `rawurldecode()`, then applies the same checks as for a plain value: the charset, the 64-character limit (on the decoded value) and the pattern of the argument. nginx serves a file only when the raw URL is already the canonical spelling. `%` is not in the charset, so nginx declines every value that holds an escape, and the drop-in serves the same file a couple of milliseconds later.

The rules that prevent two different requests from sharing a file:

- **A `+` is not decoded.** `$_GET` reads a `+` as a space, and neither is in the charset, so a `+` or a `%2B` is a bypass.
- **A value is decoded once.** `%252C` decodes to `%2C`, which still holds a `%`, so it is a bypass. An invalid escape (`%zz`) is kept as written and is a bypass for the same reason. An escape for a character outside the charset (`%00`, `%2F`, `%26`) is a bypass, as the character itself is.
- **A member of a bracketed argument is checked after it is decoded.** `?genre[]=rock%2Cjazz` holds the separator, so it is a bypass, as `?genre[]=rock,jazz` is.
- **A name is never decoded.** `%75tm_source` is not `utm_source` for nginx, so it is not for PHP either: it is an argument that the cache does not know, and a bypass.

Links that Føhn builds keep the comma form, so they take the fast path. Only requests that a script encodes go to the drop-in.

### Listing values instead of writing a pattern

Most arguments have a handful of legal values, and a project knows them. Say so, and the pattern is compiled for you:

```php
cacheQueryArgs: [
    'page',                                     // any value the charset allows
    'lang' => ['fr', 'en'],                     // only these two
    'posts_per_page' => [12, 24, 48],
    'genre' => '^[a-z0-9-]+(?:,[a-z0-9-]+)*$',  // a pattern, when a list will not do
],
```

`?lang=de` is then a bypass, not a stored file. Values are quoted, so `1.5` matches `1.5` and not `165`, and an empty list matches nothing at all — "these values are allowed" with none named is a bypass rather than a free pass.

Naming a filter here is a separate step from declaring it in [query filters](/guide/query-filters), and deliberately so: the two files stay independent, and the cache never keys an argument because something else declared it. The cost is that a filter you add later is a bypass until you name it here — and a bypass reads as a slow page rather than as an error, so add the two together.

### Caching search results

`?s=` bypasses by default, and the reason is the key space rather than the query: a search takes any string a visitor can type, so keying it is one stored file per phrase anybody ever searches for, and a crawler can write them all.

Naming `s` in `cacheQueryArgs` is the opt-in, and it cannot be given without the pattern that bounds it:

```php
cacheQueryArgs: ['s' => '^[A-Za-z0-9-]{2,32}$'],
```

`s` then behaves like any other keyed arg — nginx unrolls it, the value lands in the filename, and a phrase the pattern refuses is served by WordPress exactly as every search is today. Bound it deliberately: the pattern is the only thing standing between a search box and a directory with a file per phrase.

### Caching section responses

`foehn_sections` is keyed on every configuration, with no setting to turn on. A [section request](/guide/section-rendering) asks for the HTML of named regions of a page instead of the whole document, so it is a different response for the same URL and gets a file of its own:

```
/products/?foehn_sections=listing,pagination  →  …/products/index__foehn_sections=listing,pagination&.html
```

That is what makes filtering and paginating in place cheap: the second visitor to ask for the same selection is served off a file, by nginx, with no PHP at all. The `Fetch` component sends `foehn_sections=listing%2Cpagination`: that request reads the same file, through the drop-in (see [encoded values](#encoded-values)).

The key space is bounded without anybody bounding it. The grammar comes from the parser — lowercase `[a-z0-9-]` names, comma-separated, at most five — and a name no template declared is a 404 while a name outside the grammar is a 400. Only 200s are stored, so the files that can exist are the section combinations your templates actually declare.

Two things are not yours to change. A project **cannot ignore** `foehn_sections`: an ignored one would key a section request onto the whole page's file, so one visitor would ask for a fragment and be handed a page. And a project **cannot give it a pattern** — a widened one would key values the parser refuses.

A section `POST` is never stored. The request rule refuses every method other than `GET` (`BypassReason::Method`), and the nginx snippet sends every `POST` to PHP. Its response is sent with `Cache-Control: private, no-store`. See [Forms that post to their section](/guide/section-rendering#forms-that-post-to-their-section).

A section response always carries `X-Robots-Tag: noindex, nofollow`, cached or not: a fragment indexed on its own is a search result that leads to half a page. The drop-in replays it from the stored headers; the nginx snippet cannot read those, so it derives the same header from `$arg_foehn_sections` instead. Apache never serves a section request at all — `foehn_sections` is a keyed arg, and mod_rewrite cannot key one — so it falls through to the drop-in, which does replay it.

**Anything else** is a bypass. Add a name to `cacheQueryArgs` only when it changes the page, and to `ignoredQueryArgs` only when it does not.

Run `wp foehn cache:config --server=nginx --write` after changing either list: the snippet has the argument names compiled into it, and `wp foehn cache:status` will tell you when an installed snippet was generated from a different policy.

One asymmetry to know about: **Apache does not serve keyed args.** mod_rewrite cannot assemble the filename, so a request carrying one falls through to PHP, where the drop-in serves the right file a few milliseconds later. Correct, just not the fast path — `cache:status` says so when it applies.

### Nonces

**Pages containing nonces are cached like any other page.** State this to yourself plainly: a nonce frozen into a stored page expires with its 12–24 hour window, and a form submitted after that window fails until the page is re-rendered. Comment forms and front-end AJAX forms are affected.

Exclude them:

```php
return new PageCacheConfig(
    enabled: true,
    // By path…
    excludedPaths: ['/contact/', '/account/'],
    // …or by what the page contains, which catches a plugin's forms too.
    excludeWhenBodyContains: ['name="_wpnonce"'],
);
```

A form that posts to its own section needs no nonce: Føhn checks that a section `POST` comes from the same origin, so the page and the form stay in the cache. See [Forms that post to their section](/guide/section-rendering#forms-that-post-to-their-section).

To keep the rest of the page cached, move the form into a lazy section. The cache stores the page with a placeholder, and the body rule keeps the section response with the nonce out of the cache. See [Live data in a cached page](/guide/section-rendering#live-data-in-a-cached-page).

### Not supported in v1

Named here so nothing is assumed: device, scheme and consent variants; pre-compressed `.gz`/`.br`; cached feeds, sitemaps and REST responses; multisite; WooCommerce and any other cart-bearing page — exclude cart, checkout and account paths.

## Invalidation

Purging is what decides whether the feature is safe, so it is event-driven rather than left to the TTL.

Everything that deletes a stored page at runtime goes through one service, `PageCache\Invalidator`, with three operations: clear everything, clear the section-cache entries only, clear one URL with every variant it owns. The WordPress hooks below, `wp foehn cache:clear` and the admin controls are all callers of it. Two of them used to build a cache key from a URL with their own `parse_url()`, which is how a WP-CLI clear and an automatic purge come to disagree about which files one URL owns — and the one that disagrees quietly is the one that leaves a stale page up.

Every operation reports the same number: **stored response bodies deleted**. An entry is a body plus, usually, a headers sidecar, and the sidecar goes with its body without being counted.

Clearing one URL takes its page, its cached 404, its keyed query variants and its section fragments. Clearing the section cache takes only the variants keyed by `foehn_sections` — the whole pages and the other keyed variants sitting in the same directory are left alone.

Invalidation keeps working while `enabled` is `false`. A release that had the cache on leaves files behind, and the project switching it off is exactly the one who needs them gone.

It is the static page cache and nothing else. The discovery cache, transformed images, application transients and PHP's OPcache have their own lifecycles, and a content edit is not a reason to clear any of them.

Editing a post queues its permalink, the front page, the posts page, its post type archive, its author and month archives, every term archive it appears in, its ancestors (a parent page lists its children) and both adjacent posts (a single template renders previous/next links). Targets accumulate during the request and are acted on once, on `shutdown`, so a bulk edit does not run the same recursive delete forty times.

Hooked for you: `save_post`, `deleted_post`, `before_delete_post`, `wp_trash_post`, `untrash_post`, `attachment_updated`, `comment_post`, `transition_comment_status`, `edited_term`, `delete_term`.

The whole cache is flushed on `switch_theme`, `customize_save_after`, `wp_update_nav_menu`, `activated_plugin`, `deactivated_plugin`, a permalink structure change, an ACF options save, and an update to `home`, `siteurl`, `blogname`, `blogdescription`, `page_on_front`, `page_for_posts`, `show_on_front` or `posts_per_page`.

A page that renders a [scheduled block](/guide/scheduled-blocks#with-the-page-cache) is purged on the cron heartbeat event once the block's date has passed, at most one real cron step later. This needs no Action Scheduler.

With the redirections module of Rank Math on, a redirection that is created, changed or turned on purges the stored page of its source, or empties the cache when its source is a pattern. See [Rank Math](/guide/rank-math#redirections).

### Reaching it from your own code

```php
// Add a page only you know goes stale when a post changes.
add_filter('foehn/page_cache/purge_urls', function (array $urls, ?WP_Post $post): array {
    $urls[] = home_url('/our-numbers/');

    return $urls;
}, 10, 2);

// Or purge directly, from anywhere, with no class reference.
do_action('foehn/page_cache/purge_post', $postId);
do_action('foehn/page_cache/flush');
```

These actions are also the seam for a CDN purge integration.

### Pausing during bulk writes

A job that writes many posts — an import from an external API, a migration, a batch of Action Scheduler or WP-CLI — purges the pages of each post, the front pages and the archives again for each write. When a warmer requests the purged URLs again, the same listing pages are rendered again for each batch. For such a job, one purge at the end is enough.

`Purger::pause()` runs a callback with the purges paused:

```php
use Studiometa\Foehn\PageCache\Purger;

final readonly class ImportProducts
{
    public function __construct(
        private Purger $purger,
    ) {}

    public function __invoke(): void
    {
        $this->purger->pause(function (): void {
            // Write many posts.
        });
    }
}
```

- While the callback runs, each hook of the list above — posts, terms, `foehn/page_cache/flush`, the options and the ACF options pages — records that something changed. It queues no URL and deletes no file.
- When the callback returns or throws, and something changed, the cache is emptied once. The exception of the callback is thrown again. With `warmAfterPurge` on, the flush queues one `WarmSitemap` job.
- A `pause()` inside another one empties the cache only when the outermost one ends.
- `pause()` returns `true` when something changed during its callback.
- `isPaused()` tells a warmer of your own that listens to purges that it can skip its work.

A job that runs in batches over several requests can pause each batch without a commit, and empty the cache itself when the last batch ends. An import with no change then empties nothing:

```php
$changed = $this->purger->pause($this->importBatch(...), commit: false);

if ($changed) {
    update_option('import_changed', true);
}

// After the last batch:
if (get_option('import_changed')) {
    do_action('foehn/page_cache/flush');
}
```

Code with no `Purger` reference uses two actions. `foehn/page_cache/resume` empties the cache as the end of `pause()` does. Use `try`/`finally`, so a failure resumes too:

```php
do_action('foehn/page_cache/pause');

try {
    // Write many posts.
} finally {
    do_action('foehn/page_cache/resume');
}
```

A pause that is still open on `shutdown` — a resume that never came, a fatal error — empties the cache as a resume would.

## What a stored entry holds

A stored entry is a body, its status, and the headers the response set for itself:

```
example.com/blog/index.html                 the body
example.com/blog/index.html.headers         what that response sent, minus what the cache owns
example.com/blog/index--404.html            a 404 for the same URL, when `cacheNotFound` is on
```

### The status

A body cannot say what status it was sent with, so the name does. A 404 is stored as `index--404.html`, and the drop-in serves it as a 404.

**nginx never serves one.** The generated snippet only ever builds `index.html` and `index__variant.html`, so it does not find the 404, the request reaches PHP, and PHP answers with the right status. nginx cannot set a status on a static response without `error_page`, and this way it does not have to. The cost is that cached 404s are as fast as the drop-in, not as fast as nginx — which is the right trade for a page nobody should be reaching often.

A keyed variant can never be mistaken for a 404: a variant always ends with `&`, because each keyed argument appends one.

### The headers

The response's own headers — a `Link:` preload, a page-specific `Content-Security-Policy`, an `X-Robots-Tag` — are stored beside the body and replayed on a hit. Without that, they appeared on the miss and vanished on every hit, so the same URL answered differently depending on cache state.

Some are never stored:

| Not stored                                                                                        | Why                                                                                                                                                                              |
| ------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Set-Cookie`                                                                                      | A cookie belongs to the visitor it was minted for. Replaying one would hand that session to everybody who asked for the page next. This is a security boundary, not a preference |
| `Cache-Control`, `ETag`, `Last-Modified`, `Content-Length`, `Content-Type`, `Vary`, `Date`, `Age` | The cache computes these for the file it is actually sending; a recorded copy would contradict it                                                                                |

Every line is validated when written **and** when read, because the file sits on a disk between those two moments.

**Only the drop-in replays them.** nginx's static file module has no notion of an embedded header block, and `proxy_cache`'s stored format is nginx's own — written and read by the same module, not an interchange format. So the fast path sends the headers the snippet derives from your configuration, and the drop-in sends those plus what was recorded. If a page depends on a header it sets itself, that page is faster to exclude than to reason about.

The one header the snippet derives rather than leaves behind is the `X-Robots-Tag` of a section response, because a cached fragment that lost its `noindex` would be indexed as if it were a page.

### The gaps, stated

- **A renamed term leaves its old archive cached.** `edited_term` fires after the change, so only the new URL can be purged. The old one goes stale until the TTL sweep reaches it.
- **A page whose content depends on a post in a way the rules do not model goes stale.** The TTL and the sweep are the safety net, which is why they ship in v1 rather than later.
- **`.maintenance` is only seen by the PHP readers on a WordPress in a subdirectory.** Core writes the file next to `wp-settings.php`, and the server snippets can only test the document root above it. Maintenance windows are seconds long and plugin activation flushes the cache, so this is a note rather than a hazard.

## The headers of a hit

A hit sends these headers, from nginx and from the drop-in alike:

| Header                     | Value                                                                               |
| -------------------------- | ----------------------------------------------------------------------------------- |
| `Cache-Control`            | `public, max-age=<browserMaxAge>, must-revalidate`, or the value of `cacheControl`  |
| `Vary`                     | `Cookie, Accept-Encoding`                                                           |
| `ETag`, `Last-Modified`    | Computed for the stored file                                                        |
| `X-Robots-Tag`             | `noindex, nofollow` on a section response only                                      |
| `X-Content-Type-Options`   | `nosniff`, or the value of `responseHeaders`. nginx only, see below                 |
| `X-Foehn-Cache`, `-Via`    | `HIT` and the reader. nginx always sends them; the drop-in only with `debugHeaders` |
| Each `responseHeaders` one | The value you set. nginx only, see below                                            |

The drop-in also replays the headers the page recorded ([see above](#the-headers)).

The Apache block sets `X-Foehn-Cache`, `X-Foehn-Cache-Via` and `Vary` only. It does not write `cacheControl` or `responseHeaders`. Apache merges the headers of the server configuration into the `.htaccess` ones, so a server-level header is not lost on an Apache hit.

### `Cache-Control`

Set `cacheControl` to send another value. For example, a site that migrates from WP Rocket and must keep the browser from storing the page:

```php
return new PageCacheConfig(
    enabled: true,
    cacheControl: 'no-cache, no-store, must-revalidate',
);
```

The value replaces the whole header, and `browserMaxAge` then has no effect. Without `no-store`, a browser can keep the page in its back/forward cache, and a shared cache can store it.

### Server-level headers and nginx

nginx has one rule that removes headers from hits: **a `location` that has its own `add_header` drops every `add_header` of the `server` (and `http`) level.** The headers are not merged. The cache location of the generated snippet has its own `add_header` lines, so a page that nginx serves from the cache does not get the server-level headers. The same page rendered by PHP gets them, because the PHP location has no `add_header` of its own.

The snippet sends `X-Content-Type-Options: nosniff` on every hit, so a hit has it although the cache location drops the server-level one. A value in `responseHeaders` replaces it, so a hit has the header once.

The Laravel Forge nginx template is an example. It sets these lines at server level:

```nginx
server {
    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-XSS-Protection "1; mode=block";
    add_header X-Content-Type-Options "nosniff";

    include /path/to/project/config/nginx/foehn-page-cache.conf;
    # ...
}
```

With the snippet installed, a miss has the three headers and a hit from nginx has only `X-Content-Type-Options`, which the snippet sends. The stored headers do not help: nginx cannot replay them, and they never contain the headers that nginx adds.

You have two options.

**1. List the server-level headers in `responseHeaders`.** This is the recommended option. Copy each server-level `add_header` into the configuration (`X-Content-Type-Options` is not necessary), then regenerate the snippet with `wp foehn cache:config --server=nginx --write` and reload nginx:

```php
return new PageCacheConfig(
    enabled: true,
    responseHeaders: [
        'X-Frame-Options' => 'SAMEORIGIN',
        'X-XSS-Protection' => '1; mode=block',
    ],
);
```

The snippet writes them into the cache location, so a hit from nginx has the same headers as a miss. When you change a server-level header, change it here too: `wp foehn cache:status` shows the snippet as outdated until you regenerate it.

**2. Do not install the nginx snippet.** The drop-in then serves every hit through the PHP location, which keeps the server-level headers. A hit costs a few milliseconds instead of one, and the cache directory is not protected by the snippet.

`responseHeaders` is for static headers. Some rules apply:

- The names contain letters, digits and hyphens only. A name is listed once, whatever its case.
- The values are printable ASCII, without `"`, `\` or `$`, and without spaces at the start or the end. The same rule applies to `cacheControl`.
- A header that the cache sets itself (`Cache-Control`, `Vary`, `ETag`, `Content-Type`, `Set-Cookie`, `X-Robots-Tag`, `X-Foehn-Cache` and the other [headers that are never stored](#the-headers)) is refused. Use `cacheControl` for `Cache-Control`.

A value that breaks these rules makes `wp foehn cache:config` fail, for nginx and for Apache. A `cacheControl` value that breaks them also stops the drop-in from serving hits, and `wp foehn cache:status` then shows a warning in place of "The page cache is active". It never stops WordPress: the page is rendered by PHP.

PHP never sends the `responseHeaders`: not on a page that PHP renders, and not on a hit from the drop-in. Both are PHP responses, and the web server adds its server-level headers to them. Sending them from PHP too would send each one twice.

## TTL and the sweep

`ttl` is the number of seconds a stored page stays servable, and `0` means "until something purges it".

Neither nginx's `try_files` nor `mod_rewrite` can look at a file's age, so on those two paths the TTL is enforced by an hourly sweep rather than per request. **With a `ttl` set, the sweep interval is the real bound on how stale a served page can be.** The drop-in enforces it exactly, because it is PHP.

## Deploying

```bash
composer install && wp foehn cache:config --server=nginx --write && wp foehn cache:clear
```

Use `--server=apache` on Apache. `cache:config` stops with an error when `--server` is missing.

`composer install` already removes `wp-content/cache/foehn/` through the installer plugin, so `cache:clear` is belt and braces on a deploy that ran it. With [bucket storage](#storing-pages-in-the-bucket), `cache:clear` is necessary: the bucket keeps the pages through a deploy. Traffic refills the cache; `wp foehn cache:warm` fills it up front if you would rather the first visitor did not pay for a render.

## Storing pages in the bucket

By default, each instance of a site stores pages on its own disk. On a site with more than one instance, for example several containers behind a load balancer, a purge runs on one instance only. The other instances serve stale pages until the sweep removes them.

Bucket storage keeps one cache for all instances. Pages go to the bucket that [`humanmade/s3-uploads`](/guide/uploads) already uses, under the `cache/pages/` prefix, and nginx serves hits from the bucket:

```php
// app/page-cache.production.config.php
use Studiometa\Foehn\Config\PageCacheConfig;
use Studiometa\Foehn\Config\PageCacheStorage;

return new PageCacheConfig(
    enabled: true,
    storage: PageCacheStorage::Bucket,
);
```

Use it only when the site runs on more than one instance. On one instance, disk storage is faster and has fewer conditions.

What changes:

- **nginx only.** `wp foehn cache:config --server=nginx` writes a variant that sends each accepted request to the object, and a missing object (`403` or `404`) to PHP. A bucket that fails or does not answer (`500`, `502`, `503` or `504`) also sends the request to PHP, so the site stays up when the bucket is down. The bypass rules do not change. The drop-in does not read a bucket, and Apache is not supported: `cache:config --server=apache` refuses, and `cache:status` says so.
- **The same variables as the uploads.** The snippet reads `S3_UPLOADS_BUCKET`, `S3_UPLOADS_ENDPOINT`, `S3_UPLOADS_PATH_STYLE`, `S3_UPLOADS_PROXY_HOST`, `S3_UPLOADS_PROXY_SCHEME` and `S3_UPLOADS_PROXY_RESOLVER`, as the [Docker image](/guide/docker-image) does for `/wp-content/uploads/`. They are in the policy hash, so `cache:status` reports an include written for another bucket. The Docker image generates the snippet at boot, as for disk storage. When the bucket host is a service on a Docker network, as in ddev, set `S3_UPLOADS_PROXY_RESOLVER=127.0.0.11`: the default public resolvers cannot resolve it.
- **Slower hits.** A hit is a round trip from nginx to the bucket, about 10 to 50 ms in the same region, against about 1 ms from disk.
- **The write comes after the response.** On a miss, PHP sends the page, then writes the object.
- **Deploys must clear the cache.** On disk, `composer install` removes the cache. A bucket keeps pages rendered by the old templates, so the release step must run `wp foehn cache:clear`.
- **The bucket must allow anonymous reads.** nginx reads the bucket without credentials, like the uploads. The objects are written at the bucket's own visibility, without a `public-read` ACL, as for [image transforms](/guide/images): the bucket policy that lets nginx read the uploads also lets it read the pages. Anybody can read a cached page from the bucket host. This is the HTML the site sends to anonymous visitors, but it is duplicate content, and a section fragment read from the bucket host has no `noindex` header.
- **No headers sidecar and no stored 404.** Only the drop-in replays recorded headers and serves a stored 404, and it does not read a bucket. `cacheNotFound` has no effect.
- **The sweep lists the bucket.** With a `ttl`, the hourly sweep reads the age of each object from a listing: one request for each 1,000 objects.

A missing bucket configuration never stops the site: nothing is stored, and every page is rendered. `wp foehn cache:status` shows a warning in place of "The page cache is active".

## Warming

A warm request is a real HTTP request, with no cookies and an `X-Foehn-Warm: 1` header. The cache stores the response as it stores any anonymous visit.

### The URL list

`wp foehn cache:warm` and the warm-up after a full flush read the home page and the sitemap. By default this is the core WordPress sitemap (`/wp-sitemap.xml`), or the sitemap index of Rank Math when its sitemap module is on. Yoast and other SEO plugins also turn the core sitemap off, so set `warmSitemap` to the sitemap that the plugin publishes:

```php
return new PageCacheConfig(
    enabled: true,
    warmSitemap: '/sitemap_index.xml',
);
```

A path that starts with `/` is read from `home_url()`, so the same configuration works in production, in staging and on a local copy. A full URL (`https://example.com/sitemap_index.xml`) is read as it is.

Føhn reads that URL with the WordPress HTTP API. It follows a sitemap index to its sitemaps, at most two levels down, and reads the `<loc>` of each page. It stops at 50,000 URLs. A sitemap that does not answer `200` adds no URLs. The core sitemap is read in the same way, because a multilingual plugin such as Polylang adds its languages to the published sitemap. So the server must be able to request the URL of the site.

When the list has only the home page, `cache:warm` shows a warning with the URL of the sitemap. Open this URL: it must answer `200` and list the pages. Outside production, Føhn turns the core sitemap off, so a staging site with the page cache on shows this warning.

Two rules remove URLs from the list:

- **`warmExclude`**: regular expressions without delimiters, matched anywhere in the full URL. `'/test-form/'` excludes `https://example.com/test-form/` and `https://example.com/en/test-form/thanks/`. A pattern that does not compile, or that contains `#`, matches nothing.
- **What the cache does not store**: a URL on another host, a query string that the cache does not key, or a path under `excludedPaths`. A warm request for these URLs costs a render and stores nothing.

```php
return new PageCacheConfig(
    enabled: true,
    excludedPaths: ['/account/'],
    warmExclude: ['/test-form/', '^https://example\.com/print/'],
);
```

### Warming after a purge

With `warmAfterPurge` on, a purge queues the warm-up of the pages that it removed. A site that migrates from WP Rocket gets the same behaviour as its preload:

```php
return new PageCacheConfig(
    enabled: true,
    warmAfterPurge: true,
);
```

- **A content change**: on `shutdown`, after the purge, Føhn queues one `WarmUrl` job for each purged URL. The `page/**` pages of an archive are not warmed; traffic fills them again.
- **A full flush**: Føhn queues one `WarmSitemap` job and no job for each URL. That job reads the sitemap later and queues one `WarmUrl` job for each URL. The sitemap is not read during the request that flushed the cache. Every full flush does this: a flush after a menu or option change, `wp foehn cache:clear`, and the **Clear** button of the Føhn dashboard. `wp foehn cache:clear --page=<url>` queues no warm-up.

The jobs go through Action Scheduler, in the `foehn-page-cache` group. Each URL is queued once for each request, and the same `warmExclude` and storage rules apply. Without Action Scheduler, nothing is queued: Føhn does not make warm requests during the request that saved the post. In an environment that `environments` does not list, nothing is queued either: `wp foehn cache:clear` still empties the cache there, but it does not queue a warm-up.

## Speculative loading

WordPress 6.8 and later add speculation rules to each page. The browser then prefetches a page before the visitor opens it. The WordPress default is `conservative`: the browser prefetches a link only when the visitor presses on it. WordPress does not change this default when a site has a page cache.

With the page cache on, a prefetch is a hit on a stored file, so it costs almost nothing on the server. So while the cache is on, Føhn sets the default to `moderate`: the browser prefetches a link when the pointer stays on it for a short time, and the next page opens sooner. In an environment that `environments` does not list, WordPress keeps its own default.

Change it with `speculationEagerness`, or give `null` to leave WordPress alone:

```php
<?php
// theme/app/page-cache.production.config.php

use Studiometa\Foehn\Config\PageCacheConfig;
use Studiometa\Foehn\Config\SpeculationEagerness;

return new PageCacheConfig(
    enabled: true,
    speculationEagerness: SpeculationEagerness::Eager,
);
```

Føhn changes only the default. These still win:

- the `WP_SPECULATIVE_LOADING_DEFAULT_EAGERNESS` constant or environment variable of WordPress (7.1 and later);
- a plugin that sets an eagerness with the `wp_speculation_rules_configuration` filter.

## Commands

| Command                                        | What it does                                                                                                                                     |
| ---------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------ |
| `wp foehn cache:clear [--page=<url>]`          | Empty the cache and the [Twig cache](/api/timber-config#twig-cache), or drop one URL along with its `page/**` subtree. Reports pages, not files. |
| `wp foehn cache:status`                        | Whether it is on, whether it is on _here_, where it writes, what is in it, and which readers are installed.                                      |
| `wp foehn cache:config --server=nginx\|apache` | Print the server config, or write it with `--write`.                                                                                             |
| `wp foehn cache:warm [--sync] [--limit=<n>]`   | Request every URL in the sitemap. Queued through Action Scheduler unless `--sync`. See [Warming](#warming).                                      |

The same operations are available from the browser, on the Føhn admin page and in the admin bar — see [Admin Cache Controls](/guide/admin-cache-controls).

## Debugging

With `WP_DEBUG` on — or `debugHeaders: true` — every response says what happened and which reader decided it:

```
X-Foehn-Cache: HIT
X-Foehn-Cache-Via: nginx
```

```
X-Foehn-Cache: BYPASS
X-Foehn-Cache-Reason: cookie
X-Foehn-Cache-Via: php
```

`X-Foehn-Cache-Via` is the one to watch. A broken nginx snippet hides behind a working drop-in indefinitely, because both answer `HIT`; the only difference is the reader. If you expected `nginx` and see `php`, the include is not being matched.

Reasons are the machine-readable version of the table above: `disabled`, `environment`, `method`, `post-data`, `host`, `path`, `query-string`, `cookie`, `excluded-path`, `maintenance`, `cli`, `ajax`, `cron`, `rest`, `xmlrpc`, `do-not-cache`, `smoke`, `admin`, `feed`, `trackback`, `robots`, `embed`, `preview`, `customize-preview`, `search`, `logged-in`, `password-required`, `status`, `content-type`, `redirect`, `body-too-short`, `body-incomplete`, `body-excluded`, `expired`, `not-cached`.

Every stored page also ends with a marker, so "is this the cached one?" is answerable from a browser:

```html
<!-- foehn cache: 2026-08-19T14:48:19+00:00 -->
```

The stored file and the live response are byte-identical, marker included.

### Two things that will confuse you locally

- **Case is not folded.** nginx's `$uri` preserves case and no `map` can lowercase it, so lowercasing in PHP would be a permanent miss on the fast path. `/Blog/` and `/blog/` are two entries. On a case-insensitive filesystem — a macOS host running ddev — those two do collide on one file, which is a development-environment quirk and not what production does.
- **A template edit does not invalidate anything.** Purging is driven by content changes. This is why the cache is production-only by default; if you enable it locally, `wp foehn cache:clear` is the reload button.

## Hardening that comes with it

The generated snippets make everything under `wp-content/cache/` unreachable from outside — including any `.php` file written there, which the discovery cache does. That is worth having whether or not you use the page cache, and it is one of the reasons to install the server config rather than relying on the drop-in alone.

`cacheNotFound` is off by default, and not only because a cached 404 is rarely worth having: with it on, a crawler asking for a million made-up URLs writes a million directories. Turning it on wants a bound on the entry count that v1 does not provide.
