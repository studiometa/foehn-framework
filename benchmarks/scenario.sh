#!/usr/bin/env bash
# Switch the benchmark site to one scenario, on the same install and content.
#
#   benchmarks/scenario.sh wp-default        WordPress + Twenty Twenty-Five, no Føhn
#   benchmarks/scenario.sh php-baseline      the starter's pages in plain PHP templates, no Timber
#   benchmarks/scenario.sh timber            the starter's pages with Timber alone, no Føhn
#   benchmarks/scenario.sh sage              the starter's pages with Sage and Acorn, no Føhn
#   benchmarks/scenario.sh foehn             the starter, discovery cache on, page cache off
#   benchmarks/scenario.sh foehn-page-cache  the starter, page cache on and served by nginx
#   benchmarks/scenario.sh foehn-page-cache-php  as foehn-page-cache, hits served by the PHP drop-in
#   benchmarks/scenario.sh wpsc-php          the starter, WP Super Cache in Simple mode (PHP)
#
# Each run starts from the same state: no stored page, no nginx page cache rules,
# no override file. Then it applies the scenario, checks it with a probe, removes
# the probe, restarts PHP-FPM so that OPcache is empty, warms each URL and prints
# one line per URL.
#
# Run it again after a restart of the container: the boot of the image installs
# the page cache rules again.
set -euo pipefail

cd "$(dirname "$0")"

scenario="${1:-}"
case "$scenario" in
    wp-default | php-baseline | timber | sage | foehn | foehn-page-cache | foehn-page-cache-php | wpsc-php) ;;
    *)
        echo "Usage: $0 <wp-default|php-baseline|timber|sage|foehn|foehn-page-cache|foehn-page-cache-php|wpsc-php>" >&2
        exit 64
        ;;
esac

export BENCH_PROJECT="${BENCH_PROJECT:-foehn-bench}" BENCH_PORT="${BENCH_PORT:-8081}"
export COMPOSE_PROJECT_NAME="$BENCH_PROJECT"
base_url="${BENCH_URL:-http://127.0.0.1:$BENCH_PORT}"
warm_count="${BENCH_WARM:-5}"
mapfile -t paths < <(grep -v '^\s*$' urls.txt)

compose() { docker compose -f compose.yml "$@"; }
as_root() { compose exec -T -u root -w /app wordpress sh -c "$1"; }
wp() { compose exec -T -u application -w /app wordpress wp "$@"; }

content=/app/web/wp-content
rules=/opt/docker/etc/nginx/vhost.common.d/40-foehn-page-cache.conf
override=/app/theme/app/page-cache.production.config.php
probe="$content/mu-plugins/zz-bench-probe.php"
wpsc_dir="$content/plugins/wp-super-cache"
wpsc_config="$content/wp-cache-config.php"
hit_probe_ini=/usr/local/etc/php/conf.d/zz-bench-hit-probe.ini
hit_probe_log=/tmp/bench-hit-probe.log

restart_services() {
    as_root "nginx -t -q && supervisorctl restart php-fpm:php-fpmd nginx:nginxd > /dev/null"
    # Wait until PHP answers again.
    for _ in $(seq 1 50); do
        if curl -fs -o /dev/null "$base_url/healthcheck"; then
            return 0
        fi
        sleep 0.2
    done
    echo "The site does not answer after the restart." >&2
    exit 1
}

clear_pages() {
    as_root "rm -rf $content/cache/foehn/pages $content/cache/supercache/*"
}

echo "==> Scenario: $scenario"

# A common starting point.
#
# The image's cron runs `wp cron event run --due-now` every 15 minutes. It is
# turned off so that no cron tick runs on the CPUs of the site during a load test.
as_root "rm -f /etc/periodic/*/foehn-cron $rules $override $probe $hit_probe_ini"
# WP Super Cache (`wpsc-php`) off, without its deactivation hook: the hook
# edits wp-config.php and deletes advanced-cache.php. Then its configuration
# and its files.
wp eval 'deactivate_plugins("wp-super-cache/wp-cache.php", true);'
as_root "chown root:root $content && rm -rf $wpsc_config $content/cache/supercache $content/cache/meta $content/cache/blogs $content/cache/.htaccess $content/cache/index.html"
as_root "if [ -f $content/advanced-cache.php.off ]; then mv $content/advanced-cache.php.off $content/advanced-cache.php; fi"
clear_pages

case "$scenario" in
    wp-default)
        wp theme activate twentytwentyfive --quiet
        # The page cache drop-in boots Føhn's page cache server on each request,
        # before WordPress. Without the file, WordPress does not load it.
        as_root "mv $content/advanced-cache.php $content/advanced-cache.php.off"
        ;;
    php-baseline)
        # The starter's pages in plain PHP templates (themes/php-baseline): the
        # same HTML as `timber` and `foehn`, no Timber and no Føhn.
        wp theme activate php-baseline --quiet
        as_root "mv $content/advanced-cache.php $content/advanced-cache.php.off"
        ;;
    timber)
        # The starter's pages with Timber alone (themes/timber-baseline): the same
        # HTML as `foehn`, no Føhn code. No drop-in, as in `wp-default`.
        wp theme activate timber-baseline --quiet
        as_root "mv $content/advanced-cache.php $content/advanced-cache.php.off"
        as_root "rm -rf $content/cache/timber-baseline"
        ;;
    sage)
        # The starter's pages with Sage 11 and Acorn (themes/sage): the same HTML
        # as `php-baseline`, no Føhn. As Sage's deployment guide says for
        # production: the caches of Acorn (configuration, views...) are built
        # before the first request.
        wp theme activate sage --quiet
        as_root "mv $content/advanced-cache.php $content/advanced-cache.php.off"
        as_root "rm -rf $content/cache/acorn"
        wp acorn optimize:clear --quiet
        wp acorn optimize --quiet
        ;;
    foehn)
        wp theme activate starter-theme --quiet
        as_root "cp /opt/bench/page-cache-off.config.php $override"
        wp foehn discovery:generate --clear | grep '^Success'
        ;;
    foehn-page-cache)
        wp theme activate starter-theme --quiet
        wp foehn discovery:generate --clear | grep '^Success'
        # The boot script of the runtime image: it runs `wp foehn cache:config
        # --server=nginx` as `application` and installs the rules.
        as_root ". /opt/docker/provision/entrypoint.d/40-nginx-page-cache.sh"
        as_root "test -f $rules"
        ;;
    foehn-page-cache-php)
        wp theme activate starter-theme --quiet
        wp foehn discovery:generate --clear | grep '^Success'
        # The same boot script, with the switch the image reads to install no
        # rules: every request goes to PHP-FPM, and the drop-in
        # advanced-cache.php serves the stored pages.
        as_root "export FOEHN_PAGE_CACHE_CONFIG=false; . /opt/docker/provision/entrypoint.d/40-nginx-page-cache.sh"
        as_root "test ! -f $rules"
        ;;
    wpsc-php)
        wp theme activate starter-theme --quiet
        as_root "cp /opt/bench/page-cache-off.config.php $override"
        wp foehn discovery:generate --clear | grep '^Success'
        # The drop-in of WP Super Cache in place of Føhn's. The plugin asks for
        # two constants in wp-config.php, which belongs to root, so they go on
        # top of its own advanced-cache.php. WPSC_SUPERCACHE_PORT: WP Super Cache
        # serves its static files only for a Host with no port, or with this one.
        wpsc_port="$(printf '%s' "$base_url" | sed -n 's|^[a-z]*://[^/:]*:\([0-9]*\).*|\1|p')"
        as_root "mv $content/advanced-cache.php $content/advanced-cache.php.off"
        as_root "{ echo '<?php'; echo \"define( 'WPCACHEHOME', '$wpsc_dir/' );\"; echo \"define( 'WPSC_SUPERCACHE_PORT', ${wpsc_port:-0} );\"; tail -n +2 $wpsc_dir/advanced-cache.php; } > $content/advanced-cache.php"
        # Activate, then "Caching On (Recommended)" on the Easy tab. The plugin
        # writes its configuration with a rename in wp-content/, so the folder
        # belongs to `application` for these two commands only.
        as_root "cp $wpsc_dir/wp-cache-config-sample.php $wpsc_config && chown application:application $content $wpsc_config"
        wp plugin activate wp-super-cache --quiet
        wp eval-file /opt/bench/wpsc-easy-setup.php
        as_root "chown root:root $content $wpsc_config"
        as_root "grep -E '^\\\$(cache_enabled|super_cache_enabled|wp_cache_mod_rewrite|cache_compression|wp_cache_not_logged_in|cache_max_time|wp_cache_slash_check) ' $wpsc_config" | sed 's/^/  wpsc: /'
        as_root "grep -q '^\\\$cache_enabled = true;' $wpsc_config && grep -q '^\\\$wp_cache_mod_rewrite = 0;' $wpsc_config"
        ;;
esac

# Menu locations are theme mods: each theme keeps its own. MenusSeeder sets them
# for starter-theme only, and a switch from a theme without these locations
# (Twenty Twenty-Five) loses them. Without menus, the HTML is not the same and the
# page runs 9 fewer queries. So the active theme gets the starter's locations,
# and the script stops when one is missing.
if [ "$scenario" != wp-default ]; then
    wp eval '$l = get_option("theme_mods_starter-theme")["nav_menu_locations"] ?? []; set_theme_mod("nav_menu_locations", $l); foreach (["header", "footer", "legal"] as $x) { if (empty(get_nav_menu_locations()[$x])) { fwrite(STDERR, "No menu at $x\n"); exit(1); } }'
fi

if [[ "$scenario" == foehn* ]]; then
    wp foehn discovery:status | grep -E '^(Strategy|Success|Warning|Error)' | sed 's/^/  discovery: /'
    wp foehn cache:status | grep -E '^(Enabled|Environment):' | sed 's/^/  page cache: /'
fi

# The probe: one request per URL, with a must-use plugin that reports which
# theme rendered the page and whether any Føhn class was loaded.
echo "==> Probe (PHP render, the probe is removed afterwards)"
as_root "cp /opt/bench/probe.php $probe"
restart_services
for path in "${paths[@]}"; do
    header="$(curl -sS -o /dev/null -D - "$base_url$path" | tr -d '\r' | grep -i '^x-bench-probe:' || true)"
    printf '  %-26s %s\n' "$path" "${header:-X-Bench-Probe: (none)}"
done
as_root "rm -f $probe"

# What the probe requests stored is thrown away, so the warm-up stores pages
# rendered without it.
clear_pages
restart_services

echo "==> Warm-up ($warm_count requests per URL)"
for path in "${paths[@]}"; do
    for _ in $(seq 1 "$warm_count"); do
        curl -fsS -o /dev/null "$base_url$path"
    done
done

echo "==> Verification"
for path in "${paths[@]}"; do
    headers="$(curl -sS -o /tmp/foehn-bench-body.$$ -D - -w 'status=%{http_code} bytes=%{size_download}\n' "$base_url$path" | tr -d '\r')"
    status_bytes="$(printf '%s\n' "$headers" | grep '^status=')"
    cache="$(printf '%s\n' "$headers" | grep -i '^x-foehn-cache:' | sed 's/^[^:]*: //' || true)"
    via="$(printf '%s\n' "$headers" | grep -i '^x-foehn-cache-via:' | sed 's/^[^:]*: //' || true)"
    html="no-html"
    if grep -qi '</html>' /tmp/foehn-bench-body.$$; then
        html="html"
    fi
    printf '  %-26s %s %s cache=%s via=%s\n' "$path" "$status_bytes" "$html" "${cache:--}" "${via:--}"
done
rm -f /tmp/foehn-bench-body.$$

if [ "$scenario" = "foehn-page-cache" ]; then
    echo "==> Stored pages"
    as_root "find $content/cache/foehn/pages -name 'index.html' | sed 's|^|  |'"

    # nginx sends `X-Foehn-Cache-Via: nginx` only from the location of the
    # generated rules. The proof that PHP is not needed: stop PHP-FPM and ask
    # again. A 200 with the same bytes can only come from the stored file.
    echo "==> With PHP-FPM stopped"
    as_root "supervisorctl stop php-fpm:php-fpmd > /dev/null"
    for path in "${paths[@]}"; do
        line="$(curl -sS -o /dev/null -D - -w 'status=%{http_code} bytes=%{size_download}\n' "$base_url$path" | tr -d '\r')"
        printf '  %-26s %s via=%s\n' "$path" \
            "$(printf '%s\n' "$line" | grep '^status=')" \
            "$(printf '%s\n' "$line" | grep -i '^x-foehn-cache-via:' | sed 's/^[^:]*: //' || echo -)"
    done
    as_root "supervisorctl start php-fpm:php-fpmd > /dev/null"
fi

# The proof that PHP serves each hit, and what it loads first. A shutdown
# function in `auto_prepend_file` (wp/hit-probe.php) logs each request that
# reaches PHP-FPM: a line per URL means nginx did not serve it. The probe is
# removed and PHP-FPM restarted afterwards, then the URLs are warmed again.
if [ "$scenario" = "foehn-page-cache-php" ] || [ "$scenario" = "wpsc-php" ]; then
    echo "==> Hits served by PHP (the probe is removed afterwards)"
    as_root "test ! -f $rules"
    as_root "echo 'auto_prepend_file = /opt/bench/hit-probe.php' > $hit_probe_ini && rm -f $hit_probe_log"
    restart_services
    since="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
    for path in "${paths[@]}"; do
        # The last HTML comment of the page: the cache layer that stored it.
        comment="$(curl -sS "$base_url$path" | grep -o '<!-- [^>]*-->' | tail -n 1 || true)"
        printf '  %-26s %s\n' "$path" "${comment:-no comment}"
    done
    as_root "cat $hit_probe_log" | sed 's/^/  probe: /'
    compose logs --no-log-prefix --since "$since" wordpress | grep 'php-fpm:access' | grep -v healthcheck | sed 's/^/  /' || true
    as_root "rm -f $hit_probe_ini $hit_probe_log"
    restart_services
    for path in "${paths[@]}"; do
        for _ in $(seq 1 "$warm_count"); do
            curl -fsS -o /dev/null "$base_url$path"
        done
    done
fi

echo "==> Ready: $scenario"
