#!/usr/bin/env bash
# Build the benchmark site and seed it, from scratch. Safe to run again: each run
# removes the old container and database first and gives the same site.
#
#   benchmarks/setup.sh
#
# Then choose a scenario with benchmarks/scenario.sh.
set -euo pipefail

cd "$(dirname "$0")"
root="$(cd .. && pwd)"

export BENCH_PROJECT="${BENCH_PROJECT:-foehn-bench}" BENCH_PORT="${BENCH_PORT:-8081}"
export COMPOSE_PROJECT_NAME="$BENCH_PROJECT"
export RUNTIME_IMAGE="${RUNTIME_IMAGE:-foehn-bench-runtime:local}"

compose() { docker compose -f compose.yml "$@"; }
wp() { compose exec -T -u application -w /app wordpress wp "$@"; }

echo "==> Building the runtime image ($RUNTIME_IMAGE, target db)"
docker build --target db -t "$RUNTIME_IMAGE" "$root/docker/wordpress"

echo "==> Removing the old site and its database"
compose down --volumes --remove-orphans

echo "==> Building the site image"
compose build

# The starter keeps no composer.lock. The first build resolves the versions and
# this copies the lock out, so that the next builds install the same versions.
if [ ! -f starter/composer.lock ]; then
    echo "==> Writing benchmarks/starter/composer.lock"
    docker run --rm --entrypoint cat "$BENCH_PROJECT-site:local" /app/composer.lock > starter/composer.lock
fi

echo "==> Starting the container"
compose up -d --wait

# The image starts MariaDB twice: a provisioning server at boot, then the one
# supervisord keeps. Wait for the second one, and for three answers in a row.
echo "==> Waiting for the database"
ok=0
for _ in $(seq 1 120); do
    if compose exec -T wordpress supervisorctl status mariadb:mariadbd 2> /dev/null | grep -q RUNNING \
        && wp db query 'SELECT 1' > /dev/null 2>&1; then
        ok=$((ok + 1))
        [ "$ok" -ge 3 ] && break
    else
        ok=0
    fi
    sleep 1
done
wp db query 'SELECT 1' > /dev/null

echo "==> Installing WordPress"
wp core install \
    --url=http://127.0.0.1:8081 \
    --title='Foehn benchmark' \
    --admin_user=admin \
    --admin_password=benchmark \
    --admin_email=admin@example.com \
    --skip-email
wp rewrite structure '/%postname%/'
wp theme activate starter-theme

echo "==> Seeding the content"
wp eval-file /opt/bench/seed.php
# The starter's own seeder: its header, footer and legal menus.
wp foehn seed --force
wp rewrite flush

echo "==> Done. Choose a scenario: benchmarks/scenario.sh <wp-default|php-baseline|timber|sage|foehn|foehn-page-cache|foehn-page-cache-php|wpsc-php>"
