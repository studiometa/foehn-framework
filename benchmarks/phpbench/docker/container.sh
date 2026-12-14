#!/bin/sh
# Run in the benchmark container by run.sh. Do not run it on the host.
#
# 1. Start MariaDB (the provisioning script of the `-db` image) and make one
#    database per project.
# 2. Install WordPress for the starter (seeded as the HTTP benchmark) and for the
#    demo (its plugins active).
# 3. Run PHPBench, and write the results to /results.
#
# Arguments go to `phpbench run`, for example `--filter=TwigBench`, except
# `--exec <command>`, which runs the command after the install, in place of PHPBench.
set -eu

src=/bench/src
results=/results

if php -m | grep -qi xdebug; then
    echo "Xdebug is loaded. Stop: the numbers would be wrong." >&2
    exit 1
fi

if [ "$(php -r 'echo (int) ini_get("opcache.enable_cli");')" != 1 ]; then
    echo "OPcache is off for the CLI. Stop." >&2
    exit 1
fi

echo "==> Starting MariaDB"
DB_NAME=starter sh /opt/docker/provision/entrypoint.d/30-mariadb.sh
mariadb --no-defaults --protocol=socket --socket=/run/mysqld/mysqld.sock --user=root <<SQL
CREATE DATABASE IF NOT EXISTS demo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON demo.* TO '$DB_USER'@'localhost';
FLUSH PRIVILEGES;
SQL

wp_in() {
    project="$1"
    shift
    (cd "/bench/$project" && DB_NAME="$project" vendor/bin/wp --allow-root --quiet "$@")
}

echo "==> Installing the starter (50 posts, as the HTTP benchmark)"
wp_in starter core install --url=http://127.0.0.1 --title='Foehn benchmark' \
    --admin_user=admin --admin_password=benchmark --admin_email=admin@example.com --skip-email
wp_in starter rewrite structure '/%postname%/'
wp_in starter theme activate starter-theme
wp_in starter eval-file /bench/seed.php
wp_in starter rewrite flush

echo "==> Installing the demo (theme and plugins active)"
wp_in demo core install --url=http://127.0.0.1 --title='Foehn demo benchmark' \
    --admin_user=admin --admin_password=benchmark --admin_email=admin@example.com --skip-email
wp_in demo theme activate demo-theme
wp_in demo plugin activate --all

echo "==> Checking discovery (item counts of a scan and of a restore)"
php "$src/docker/check.php" starter
php "$src/docker/check.php" demo

# `run.sh --exec <command>`: run a command on the installed sites instead of PHPBench.
if [ "${1:-}" = "--exec" ]; then
    shift
    exec "$@"
fi

echo "==> PHPBench"
mkdir -p "$results"
cd "$src"
/bench/tool/vendor/bin/phpbench run \
    --config="$src/phpbench.json" \
    --report=foehn \
    --dump-file="$results/phpbench.xml" \
    "$@"

php "$src/docker/export.php" "$results/phpbench.xml" "$results"

if [ -n "${HOST_UID:-}" ]; then
    chown -R "$HOST_UID:${HOST_GID:-$HOST_UID}" "$results"
fi
