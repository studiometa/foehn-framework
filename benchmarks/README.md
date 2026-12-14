# HTTP benchmark site

One WordPress site in Docker, with the same install and the same content for three scenarios. This folder gives the server only. A load generator runs on other CPUs and reads `urls.txt`.

## Run it

```sh
benchmarks/setup.sh                       # build and seed, from scratch (5 to 10 minutes the first time)
benchmarks/scenario.sh wp-default         # or timber, or foehn, or foehn-page-cache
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
| `timber`           | `timber-baseline`  | Not booted, as `wp-default`. The same HTML as `foehn`, with Timber alone.     |
| `foehn`            | The starter        | Discovery cache `full`, generated before the warm-up. Page cache off.         |
| `foehn-page-cache` | The starter        | As `foehn`, and the page cache on. nginx serves the stored files with no PHP. |

- `foehn` turns the page cache off with `theme/app/page-cache.production.config.php` (`wp/page-cache-off.config.php`). The drop-in still runs, as on a production site with the cache off.
- `timber` uses `themes/timber-baseline`: the starter's Twig templates and its theme code (hooks, menus, assets, JSON-LD, context), with plain WordPress hooks and Timber in place of Føhn. Timber, Twig and `spatie/schema-org` come from the site's `vendor/`, so the versions are the starter's. Twig compiles to `wp-content/cache/timber-baseline/twig`, as Føhn does in production. `benchmarks/compare-markup.sh foehn timber` diffs the pages of the two scenarios: only the theme directory name differs (the `wp-theme-*` body class and the speculation rules, 4 bytes per page).
- `foehn-page-cache` uses the starter's own configuration, and installs the nginx rules with the image's boot script `40-nginx-page-cache.sh` (`wp foehn cache:config --server=nginx`).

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

## Server-side metrics

`metrics.sh <label>` measures what PHP does for each URL, in a pass of its own, never during a load test. Run it after `scenario.sh`.

```sh
benchmarks/scenario.sh foehn
benchmarks/metrics.sh foehn              # METRICS_REQUESTS=50, METRICS_WARM=5
node benchmarks/report.mjs               # the load test table, then the metrics table
```

1. Without the plugin: 5 warm-up requests, then 50 sequential requests per URL, timed by curl.
2. With the plugin: `wp/metrics.php` (in the image at `/opt/bench/metrics.php`, off by default) is copied to `mu-plugins/00-bench-metrics.php`, and the same requests run again.
3. The plugin is removed. The result goes to `results/<label>/metrics-<timestamp>.json`, with each sample.

The plugin sends one `X-Bench-Metrics` header (JSON) and writes nothing to disk. It keeps the page in an output buffer to send the header at `shutdown`, before WordPress flushes the buffers. Times are in ms from `REQUEST_TIME_FLOAT`, the time PHP-FPM accepted the request:

| Field                    | What it measures                                                                              |
| ------------------------ | --------------------------------------------------------------------------------------------- |
| `total`                  | to `shutdown`                                                                                 |
| `wp`, `mu`, `plugins`    | to the start of `wp-settings.php`, to `muplugins_loaded`, to `plugins_loaded`                 |
| `theme`                  | `setup_theme` → `after_setup_theme`: the theme's `functions.php`, where `Kernel::boot()` runs |
| `boot`                   | `after_setup_theme` → `wp_loaded`: Føhn's hooks on `after_setup_theme` and `init` run here    |
| `render`                 | `template_redirect` → `shutdown`                                                              |
| `memPeakReal`, `memPeak` | `memory_get_peak_usage(true)` and `(false)`                                                   |
| `queries`                | `$wpdb->num_queries` (no `SAVEQUERIES`)                                                       |
| `files`                  | `count(get_included_files())`                                                                 |
| `opcache`                | `hit`, or `miss:N` when N included files were not in OPcache                                  |
| `self`                   | the plugin's own work at `shutdown`, after `total` stops                                      |

A page served without WordPress (nginx page cache, or the page cache of `advanced-cache.php`, which answers before the must-use plugins load) has no header. The table says `n/a` for it, with its `X-Foehn-Cache` headers.

The cost of the plugin: `self` is 0.3 to 0.6 ms (the OPcache check of each included file). The hooks and the buffer add microseconds. The curl medians with and without the plugin (`curl on − off`) differ by less than the noise of a shared machine (±5 ms on 60 to 80 ms). Read the times as a breakdown of one request, not as a latency to compare with `run.sh`.
