# PageCacheConfig

Configuration for the [static page cache](/guide/page-cache).

This object is the feature's single source of truth. Four readers serve the cache — the `advanced-cache.php` drop-in, a generated nginx snippet, a generated `.htaccess` block, and the writer inside WordPress — and three of them cannot ask WordPress anything. They all derive from this object instead: the drop-in requires the config file, and `wp foehn cache:config` renders the server snippets from it. Three hand-written copies of "is this request cacheable" that drift apart is the defect the design exists to avoid.

## Signature

```php
<?php

namespace Studiometa\Foehn\Config;

final readonly class PageCacheConfig
{
    public function __construct(
        public bool $enabled = false,
        public ?string $path = null,
        public PageCacheStorage $storage = PageCacheStorage::Disk,
        public int $ttl = 0,
        public int $browserMaxAge = 0,
        public ?string $cacheControl = null,
        public array $responseHeaders = [],
        public array $environments = ['production'],
        public array $bypassCookies = ['wordpress_logged_in_', 'comment_author_', 'wp-postpass_'],
        public array $ignoredQueryArgs = [
            'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id',
            'gclid', 'fbclid', 'msclkid', 'mc_cid', 'mc_eid', '_ga', 'ref',
        ],
        public array $cacheQueryArgs = [],
        public array $excludedPaths = [],
        public array $excludeWhenBodyContains = [],
        public bool $cacheNotFound = false,
        public ?bool $debugHeaders = null,
        public bool $warmAfterPurge = false,
        public ?string $warmSitemap = null,
        public array $warmExclude = [],
        public array $hosts = [],
        public ?SpeculationEagerness $speculationEagerness = SpeculationEagerness::Moderate,
    );
}
```

## Constructor parameters

| Parameter                 | Type                                                | Default                          | Description                                                                                   |
| ------------------------- | --------------------------------------------------- | -------------------------------- | --------------------------------------------------------------------------------------------- |
| `enabled`                 | `bool`                                              | `false`                          | Master switch. Nothing is written or served while this is false.                              |
| `path`                    | `string\|null`                                      | `null`                           | Cache root. Defaults to `WP_CONTENT_DIR . '/cache/foehn/pages'`.                              |
| `storage`                 | `PageCacheStorage`                                  | `PageCacheStorage::Disk`         | Where pages are stored: local disk, or the s3-uploads bucket.                                 |
| `ttl`                     | `int`                                               | `0`                              | Seconds a stored page stays servable. `0` = until something purges it.                        |
| `browserMaxAge`           | `int`                                               | `0`                              | `max-age` sent to the browser for cached HTML.                                                |
| `cacheControl`            | `string\|null`                                      | `null`                           | The whole `Cache-Control` value of a hit. `null` builds it from `browserMaxAge`.              |
| `responseHeaders`         | `array<string, string>`                             | `[]`                             | Static headers that nginx sends on every hit.                                                 |
| `environments`            | `list<string>`                                      | `['production']`                 | Environments where caching is allowed at all.                                                 |
| `bypassCookies`           | `list<string>`                                      | three WordPress prefixes         | A request carrying one of these cookie prefixes is never served or written.                   |
| `ignoredQueryArgs`        | `list<string>`                                      | thirteen tracking args           | Stripped before the filename is computed, so tracking links still hit.                        |
| `cacheQueryArgs`          | `array<string, string\|list<scalar>>\|list<string>` | `[]`                             | Args that go into the filename, each with the pattern its value must match.                   |
| `excludedPaths`           | `list<string>`                                      | `[]`                             | URL path prefixes never cached.                                                               |
| `excludeWhenBodyContains` | `list<string>`                                      | `[]`                             | Response bodies containing one of these substrings are not stored.                            |
| `cacheNotFound`           | `bool`                                              | `false`                          | Store 404s as well as 200s.                                                                   |
| `debugHeaders`            | `bool\|null`                                        | `null`                           | Emit the `X-Foehn-Cache` headers. `null` follows `WP_DEBUG`.                                  |
| `warmAfterPurge`          | `bool`                                              | `false`                          | Queue the warm-up of the pages a purge removed.                                               |
| `warmSitemap`             | `string\|null`                                      | `null`                           | Sitemap or sitemap index to warm from: a path on the site, or a full URL.                     |
| `warmExclude`             | `list<string>`                                      | `[]`                             | Regular expressions, matched in the full URL, of URLs never warmed.                           |
| `hosts`                   | `list<string>`                                      | `[]`                             | Other hosts the site answers on, such as language subdomains.                                 |
| `speculationEagerness`    | `SpeculationEagerness\|null`                        | `SpeculationEagerness::Moderate` | How early the browser prefetches a link while the cache is on. `null` leaves WordPress alone. |

## Usage

```php
<?php
// app/page-cache.config.php

use Studiometa\Foehn\Config\PageCacheConfig;

return new PageCacheConfig(
    enabled: true,
    ttl: 8 * HOUR_IN_SECONDS,
);
```

Environment-suffixed files work as they do for every other config object, and the environment's own file wins over the plain one beside it — which is how a project enables the cache in production without enabling it on a developer's machine:

```php
<?php
// app/page-cache.production.config.php

use Studiometa\Foehn\Config\PageCacheConfig;

return new PageCacheConfig(enabled: true, ttl: 8 * HOUR_IN_SECONDS);
```

## Notes on individual options

### `enabled` and `environments`

Both guards apply. `enabled: true` with the default `environments` does nothing outside production, which `wp foehn cache:status` says out loud rather than leaving you to guess:

```
Enabled: Yes
Environment: local (allowed: production)
...
Warning: The page cache is enabled but inert in the 'local' environment.
```

### `path`

A path outside the document root is a legitimate choice, and the drop-in serves it happily — but no web server can reach a file by name from outside its own root, so `cache:config` refuses to generate a snippet and says why rather than emitting a broken one.

### `storage`

`PageCacheStorage::Disk` stores pages under `path`. `PageCacheStorage::Bucket` stores them in the `humanmade/s3-uploads` bucket, under `cache/pages/`, and `path` is not used. Use the bucket only when the site runs on more than one instance: hits are slower, only nginx serves them, and a deploy must run `wp foehn cache:clear`. See [Storing pages in the bucket](/guide/page-cache#storing-pages-in-the-bucket).

### `ttl`

Enforced exactly by the drop-in, and by an hourly `#[AsCron]` sweep on the nginx and Apache paths, because neither `try_files` nor `mod_rewrite` can look at a file's age. With a `ttl` set, the sweep interval is the real bound on staleness.

### `browserMaxAge`

`0` plus `must-revalidate` means a purge takes effect immediately, because the browser asks every time and gets a `304` when nothing changed. Raising it trades that away: a visitor holds the old page for as long as you allow, and no server-side purge can reach them.

### `cacheControl`

Left at `null`, a hit sends `public, max-age=<browserMaxAge>, must-revalidate`. A string replaces the whole value, in the drop-in and in the nginx snippet, and `browserMaxAge` then has no effect:

```php
cacheControl: 'no-cache, no-store, must-revalidate',
```

### `responseHeaders`

Static headers that a hit from nginx sends, as `name => value`. Use it for the headers your server sets at server level: an nginx `location` with its own `add_header` drops them, and the cache location has its own. PHP does not send them, on a page that it renders or on a hit from the drop-in: the server adds its server-level headers to these responses. See [The headers of a hit](/guide/page-cache#the-headers-of-a-hit).

```php
responseHeaders: [
    'X-Frame-Options' => 'SAMEORIGIN',
    'Referrer-Policy' => 'strict-origin-when-cross-origin',
],
```

A name contains letters, digits and hyphens, and is listed once, whatever its case. A value, and `cacheControl`, is printable ASCII without `"`, `\` or `$`. A header the cache sets itself is refused. The nginx snippet sends `X-Content-Type-Options: nosniff` on every hit; a value in `responseHeaders` replaces it. The getters `getCacheControl()` and `getResponseHeaders()` throw an `InvalidArgumentException` for a value that breaks these rules: `wp foehn cache:config` fails. For a `cacheControl` value, `wp foehn cache:status` also shows a warning, and the drop-in lets WordPress render the page. Re-run `wp foehn cache:config --server=nginx --write` (or `--server=apache`) after a change.

### `bypassCookies`

Prefixes, matched against cookie **names**. The three defaults are how WordPress marks a visitor as not-anonymous: logged in, a returning commenter, and someone who has entered a post password. Add your own for a plugin that personalises a page from a cookie.

### `ignoredQueryArgs`

Arg **names**, matched exactly — `utm_source` does not match `utm_sourcex`. Order does not matter: `?utm_source=a&utm_medium=b` and `?utm_medium=b&utm_source=a` read the same file, in all three readers.

Only add an arg here when it genuinely does not change the page. An arg that does change it belongs in `cacheQueryArgs` instead — where it is kept rather than dropped. A name in both lists is a contradiction, and the keyed meaning wins.

### `cacheQueryArgs`

Args that change which page is being asked for, so they belong in the key rather than in the bin:

```php
cacheQueryArgs: ['page' => '^[0-9]{1,6}$', 'lang' => '^[a-z]{2}$'],
cacheQueryArgs: ['page', 'lang'],   // shorthand: ^[A-Za-z0-9_.,\-]{1,64}$
cacheQueryArgs: ['lang' => ['fr', 'en']],   // only these values
```

A list of values becomes the pattern that matches exactly those values. See [Listing values instead of writing a pattern](/guide/page-cache#listing-values-instead-of-writing-a-pattern).

`?page=2&lang=fr` and `?lang=fr&page=2` both store as `index__lang=fr&page=2&.html`. The order in the filename is this array's order sorted by name, not the request's: every reader walks the list and asks for each name's value, which is how two spellings of one URL reach one file without nginx — which cannot sort — having to.

Each value is checked against its pattern **and** against the characters a filename may hold; your pattern can narrow that floor, never widen it. A present-but-invalid value bypasses to PHP rather than falling back to the unkeyed page. `?page=` counts as absent, and a repeated name bypasses, because nginx keeps the first occurrence and PHP the last.

An entry this cache cannot honour — a name with a space in it, a pattern that does not compile — is dropped, which leaves it an argument nobody configured, which is a bypass.

Keep the list short. Each name is one the generated snippets unroll into six nginx statements, and WordPress paginates on `/page/2/` paths rather than `?page=2`, so this is for filtered archives, `lang`, print views. Re-run `wp foehn cache:config --server=nginx --write` (or `--server=apache`) after changing it, and note that Apache cannot serve keyed args at all — those requests fall through to the drop-in.

### `excludedPaths`

Prefixes, so `'/contact/'` also excludes `/contact/thanks/`. The place to put anything that has to be rendered fresh: a nonce-bearing form, a cart, an account page.

### `excludeWhenBodyContains`

Substrings of the rendered HTML, checked before the page is stored. Catches what `excludedPaths` cannot, because it does not need to know which URLs a plugin puts a form on:

```php
excludeWhenBodyContains: ['name="_wpnonce"'],
```

### `warmAfterPurge`, `warmSitemap`, `warmExclude`

The warm-up settings. Without `warmSitemap`, the warm-up reads the sitemap index of Rank Math when its sitemap module is on, and the core WordPress sitemap otherwise. See [Warming](/guide/page-cache#warming) in the guide.

```php
warmAfterPurge: true,
warmSitemap: '/sitemap_index.xml',
warmExclude: ['/test-form/'],
```

### `hosts`

The cache stores and serves a request only for the host of `home_url()`, so a forged `Host` header cannot write a file. A site that answers on more hosts, such as the language subdomains or domains of [Polylang or WPML](/guide/multilingual#page-cache), lists them here. Each host has its own directory in the cache.

```php
hosts: ['fr.example.com', 'de.example.com'],
```

### `speculationEagerness`

While the cache is on, a prefetch is a hit on a stored file. `Moderate` lets the browser prefetch a link when the pointer stays on it. `Conservative` is the WordPress default, and `Eager` prefetches when the pointer moves over the link. `null` leaves the default of WordPress. See [Speculative loading](/guide/page-cache#speculative-loading) in the guide.

```php
use Studiometa\Foehn\Config\SpeculationEagerness;

speculationEagerness: SpeculationEagerness::Eager,
```

### `debugHeaders`

Left at `null` this follows `WP_DEBUG`, which is the right default: the headers are how the feature is debugged, and there is nothing secret in them. Set it to `true` in production while you are diagnosing something.

## Methods

| Method                                        | Returns                 | Description                                                                                                                                        |
| --------------------------------------------- | ----------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------- |
| `getPath()`                                   | `string`                | The resolved cache root.                                                                                                                           |
| `getCacheQueryArgs()`                         | `array<string, string>` | The keyed args as `name => pattern`, sorted by name, without the entries the cache cannot honour. Every reader builds the filename from this list. |
| `getIgnoredQueryArgs()`                       | `list<string>`          | The ignored args, without a name that is also keyed and without the reserved names (`foehn_sections`).                                             |
| `PageCacheConfig::variableName(string $name)` | `string`                | Static. The name of the nginx variable of an arg: `-` becomes `_`. Two args that give one variable, such as `a-b` and `a_b`, are both dropped.     |
| `getCacheControl()`                           | `string`                | The `Cache-Control` value of a hit, validated.                                                                                                     |
| `getResponseHeaders()`                        | `array<string, string>` | The `responseHeaders`, validated.                                                                                                                  |
| `wantsDebugHeaders()`                         | `bool`                  | Whether the `X-Foehn-Cache` headers are emitted.                                                                                                   |
| `allowsEnvironment(?string $environment)`     | `bool`                  | Whether caching is allowed in an environment. Defaults to the current one.                                                                         |
| `PageCacheConfig::environment()`              | `string`                | The environment, resolved without needing WordPress loaded.                                                                                        |
| `excludesPath(string $path)`                  | `bool`                  | Whether a cache key path is under one of the `excludedPaths` prefixes.                                                                             |
| `excludesFromWarmup(string $url)`             | `bool`                  | Whether a URL matches one of the `warmExclude` patterns.                                                                                           |

`environment()` is static and deliberately does not depend on WordPress being booted: the drop-in has to answer the same question before `wp-settings.php` has finished. It prefers `wp_get_environment_type()`, falls back to the `WP_ENVIRONMENT_TYPE` constant, then the `WP_ENVIRONMENT_TYPE` environment variable, then the `WP_ENV` environment variable (the Bedrock alias), then `production`. An empty value counts as absent.

## See also

- [Static Page Cache guide](/guide/page-cache) — how it works, what is never cached, and the nonce caveat
- [Caching](/guide/caching) — the object cache and transients, which are a different thing
- [Discovery Cache](/guide/discovery-cache) — the other cache under `wp-content/cache/foehn/`
