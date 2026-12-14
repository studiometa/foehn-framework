#!/usr/bin/env bash
# Switch the benchmark site to one scenario, on the same install and content.
#
#   benchmarks/scenario.sh wp-default        WordPress + Twenty Twenty-Five, no Føhn
#   benchmarks/scenario.sh timber            the starter's pages with Timber alone, no Føhn
#   benchmarks/scenario.sh foehn             the starter, discovery cache on, page cache off
#   benchmarks/scenario.sh foehn-page-cache  the starter, page cache on and served by nginx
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
    wp-default | timber | foehn | foehn-page-cache) ;;
    *)
        echo "Usage: $0 <wp-default|timber|foehn|foehn-page-cache>" >&2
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
    as_root "rm -rf $content/cache/foehn/pages"
}

echo "==> Scenario: $scenario"

# A common starting point.
#
# The image's cron runs `wp cron event run --due-now` every 15 minutes. It is
# turned off so that no cron tick runs on the CPUs of the site during a load test.
as_root "rm -f /etc/periodic/*/foehn-cron $rules $override $probe"
as_root "if [ -f $content/advanced-cache.php.off ]; then mv $content/advanced-cache.php.off $content/advanced-cache.php; fi"
clear_pages

case "$scenario" in
    wp-default)
        wp theme activate twentytwentyfive --quiet
        # The page cache drop-in boots Føhn's page cache server on each request,
        # before WordPress. Without the file, WordPress does not load it.
        as_root "mv $content/advanced-cache.php $content/advanced-cache.php.off"
        ;;
    timber)
        # The starter's pages with Timber alone (themes/timber-baseline): the same
        # HTML as `foehn`, no Føhn code. No drop-in, as in `wp-default`.
        wp theme activate timber-baseline --quiet
        as_root "mv $content/advanced-cache.php $content/advanced-cache.php.off"
        as_root "rm -rf $content/cache/timber-baseline"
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
esac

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

echo "==> Ready: $scenario"
