# HTTP benchmark site

One WordPress site in Docker, with the same install and the same content for three scenarios. This folder gives the server only. A load generator runs on other CPUs and reads `urls.txt`.

## Run it

```sh
benchmarks/setup.sh                       # build and seed, from scratch (5 to 10 minutes the first time)
benchmarks/scenario.sh wp-default         # or foehn, foehn-page-cache, foehn-page-cache-php, wpsc-php
# ... run the load test against http://127.0.0.1:8081 and the paths of urls.txt ...
benchmarks/teardown.sh                    # remove the container, the volume and the images
```

`setup.sh` can run again: it removes the old container and database first. `scenario.sh` can switch in any order. Run `scenario.sh` again after a restart of the container.

## The site

- The runtime image of `docker/wordpress/`, target `db` (MariaDB in the container), PHP 8.5, no Xdebug.
- The starter theme (`packages/starter`), installed with `composer install --no-dev --optimize-autoloader`. The Føhn packages come from this repository (path repositories, as in CI). The starter has no `composer.lock`, so the first build writes `starter/composer.lock` and the next builds use it.
- The front-end assets of the starter, built with Vite.
- `WP_ENVIRONMENT_TYPE=production`, `WP_DEBUG=false`, no WordPress pseudo-cron.
- OPcache with `validate_timestamps=0` (`php/zz-bench-opcache.ini`). `scenario.sh` restarts PHP-FPM after each change.
- The container uses CPUs 0-3 and 2 GB of memory, on `127.0.0.1:8081`. The Compose project is `foehn-bench`.
- Content (`wp/seed.php`): 50 posts with five paragraphs each, four categories, one page, permalinks `/%postname%/`. Fixed text and dates.

## The scenarios

| Scenario           | Theme              | Føhn                                                                          |
| ------------------ | ------------------ | ----------------------------------------------------------------------------- |
| `wp-default`       | Twenty Twenty-Five | Not booted. The page cache drop-in `advanced-cache.php` is moved away.        |
| `foehn`            | The starter        | Discovery cache `full`, generated before the warm-up. Page cache off.         |
| `foehn-page-cache` | The starter        | As `foehn`, and the page cache on. nginx serves the stored files with no PHP. |
| `foehn-page-cache-php` | The starter    | As `foehn-page-cache`, without the nginx rules. The drop-in serves each hit from PHP. |
| `wpsc-php`         | The starter        | As `foehn`, the Føhn drop-in moved away. WP Super Cache 3.1.7 serves each hit from PHP. |

- `foehn` turns the page cache off with `theme/app/page-cache.production.config.php` (`wp/page-cache-off.config.php`). The drop-in still runs, as on a production site with the cache off.
- `foehn-page-cache` uses the starter's own configuration, and installs the nginx rules with the image's boot script `40-nginx-page-cache.sh` (`wp foehn cache:config --server=nginx`).
- `foehn-page-cache-php` runs the same boot script with `FOEHN_PAGE_CACHE_CONFIG=false`, the switch the image reads. The script installs no rules, so every request goes to PHP-FPM, and `advanced-cache.php` gives it to `PageCache\Server`.
- `wpsc-php`: the Dockerfile downloads WP Super Cache 3.1.7 from wordpress.org (pinned SHA-256) into `wp-content/plugins/`. It stays inactive in the other scenarios. `scenario.sh` turns the Føhn page cache off as in `foehn`, moves the Føhn drop-in away, and writes the plugin's own `advanced-cache.php` with `WPCACHEHOME` and `WPSC_SUPERCACHE_PORT` on top (the plugin asks for them in `wp-config.php`, which belongs to root). Then it activates the plugin and runs the plugin's form handler of "Caching On (Recommended)" on the Easy tab (`wp/wpsc-easy-setup.php`): Simple mode, `$wp_cache_mod_rewrite = 0`, no compression, no cache for known users, the other defaults.

### Page caches served by PHP

`foehn-page-cache-php` and `wpsc-php` compare two page caches when PHP serves every hit, with no nginx fast path. For these two, `scenario.sh` adds a step after the verification: it turns on `wp/hit-probe.php` as `auto_prepend_file`, requests each URL, prints the last HTML comment, one probe line per request and the PHP-FPM access log lines, then removes the probe, restarts PHP-FPM and warms again.

The proof of a hit served by PHP, for each URL:

- The page ends with the comment of the cache that stored it: `<!-- foehn cache: … -->` or `<!-- super cache -->`.
- The nginx rules are absent (`test ! -f`), and there is no `X-Foehn-Cache-Via: nginx` header.
- The probe writes a line, and PHP-FPM logs the request: PHP answered, not nginx.
- `class-WP=absent` and `foehn-kernel=absent`: WordPress stopped in `wp-settings.php` at the drop-in, and the theme did not boot. PHP-FPM logs about 2 ms and 2 MB per hit (warm OPcache), against 70 ms or more and 6 to 14 MB for a render.

What PHP loads before it sends a hit (probe lines, local run):

| Scenario | Files | `wp-includes` | `vendor/` | Føhn | WP Super Cache | Theme | Peak memory |
| --- | --- | --- | --- | --- | --- | --- | --- |
| `foehn-page-cache-php` | 117 | 17 | 92 | 19 | 0 | 1 (`page-cache.config.php`) | about 710 KB |
| `wpsc-php` | 111 | 17 | 74 | 1 (`helpers.php`) | 12 | 0 | about 730 KB |

Both are the same depth in WordPress: `wp-settings.php` includes `advanced-cache.php` after about 17 files of `wp-includes/`, and `wp-config.php` has already loaded Composer's autoloader and its `files` (about 74 files) in both. On top of that, Føhn autoloads its page cache classes (config, `Bypass`, `CacheKey`, `Store`…) and reads the theme's config file. WP Super Cache includes `wp-cache-phase1.php`, `wp-cache-phase2.php` (4,500 lines), `wp-cache-config.php`, `wp-cache-base.php` and the six files of its `plugins/` folder. Neither loads the database, the plugins or the theme.

What is the same, and what is not:

- Compression: off for both. nginx has no `gzip`, Føhn stores plain HTML, and WP Super Cache keeps `$cache_compression = 0`. `Accept-Encoding` changes nothing. Both send `Vary: Accept-Encoding, Cookie`.
- Logged-out requests: both skip the cache on the same cookies (`wordpress_logged_in_`, `comment_author_`, `wp-postpass_`). `urls.txt` has no query string. WP Super Cache never serves a static file for a URL with a query string; Føhn keys or ignores some arguments.
- `Accept`: WP Super Cache serves a stored page only when the request does not prefer JSON. A load generator that sends `Accept: */*` or no `Accept` gets hits.
- Host: the requests must use `127.0.0.1:$BENCH_PORT`, the host of `WP_HOME`. WP Super Cache serves its static files only for a Host with no port or with `WPSC_SUPERCACHE_PORT`. Without that constant, it falls back to its `wp-cache-*.php` files and a meta file, a slower path.
- Headers of a hit: Føhn sends `Last-Modified`, `ETag`, `Cache-Control: public, max-age=0, must-revalidate` and replays the three `Link` headers WordPress sent, and answers `304` to a conditional request. WP Super Cache sends `Cache-Control: max-age=3, must-revalidate` and no validator.
- Bytes: WP Super Cache adds three comments (about 150 bytes), Føhn one (49 bytes). The speculation rules of the starter say `moderate` with the Føhn page cache on and `conservative` without it.
- Reading: Føhn opens the file, checks its age and streams it with `fpassthru()`. WP Super Cache reads it with `file_get_contents()` and `echo`.
- Expiry: WP Super Cache serves a page for 3,600 s (`$cache_max_time`), Føhn for 8 h. A load test that starts more than an hour after `scenario.sh wpsc-php` gets one render per URL. Run `scenario.sh` again just before.

## What scenario.sh does

1. Removes the stored pages, the nginx page cache rules and the override file. Turns off the image's cron job (`wp cron event run` every 15 minutes).
2. Applies the scenario.
3. Installs a probe (`wp/probe.php`, a must-use plugin), restarts nginx and PHP-FPM, and prints one `X-Bench-Probe` header per URL: the theme, whether the Føhn kernel class was loaded, and how many files of the Føhn packages PHP included.
4. Removes the probe and the stored pages, and restarts PHP-FPM again, so OPcache is empty.
5. Requests each URL 5 times (`BENCH_WARM`), then prints the status, the bytes and the cache headers of each URL.
6. For `foehn-page-cache`: lists the stored files, stops PHP-FPM, asks each URL again, and starts PHP-FPM. A `200` with PHP-FPM stopped comes from nginx.

## Differences to know before comparing

- Twenty Twenty-Five sends about 90 KB of HTML per page (inline block styles). The starter sends about 16 KB. The scenarios compare two themes, not the same markup.
- In `wp-default`, `wp-config.php` still loads `vendor/autoload.php`: it needs `vlucas/phpdotenv`. Composer then loads the `files` of the packages, `src/helpers.php` of Føhn among them (`foehn-files=1` in the probe). These files only declare functions.
- A page from the page cache ends with a comment of 49 bytes (`<!-- foehn cache: … -->`).
- PHP-FPM keeps the image default, `pm.max_children = 5`.
- The image reads `config/nginx/*.conf` of the project into the `server` block. The starter's `foehn-http.conf` is for the `http` context, so nginx does not start. `compose.yml` sets `FOEHN_NGINX_CONF_DIR` to a missing folder. The image already has the same zones and locations.
