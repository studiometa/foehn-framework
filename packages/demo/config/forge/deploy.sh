#!/usr/bin/env bash
# =============================================================================
# Forge deployment script of the demo (https://foehn-demo.ikko.dev).
#
# .github/workflows/deploy-demo.yml runs `forge deployments deploy --script-file
# packages/demo/config/forge/deploy.sh`, which uploads this file to Forge before
# it deploys. Change this file, never the script in the Forge interface.
#
# Forge runs it on server 1288103 as the `forge` user, with the FORGE_*
# variables. The site is the `studiometa/foehn-demo` mirror of packages/demo, so
# the site root is the demo root.
# =============================================================================

set -eu

cd "$FORGE_SITE_PATH"

git pull origin "$FORGE_SITE_BRANCH"

# Generates `web/` (docroot, `wp-config.php`, the theme symlink) through
# studiometa/foehn-installer. No lockfile: the demo installs the release its
# composer.json pins and resolves the rest on the day.
# A lock left on the server pins the previous release, so remove it first.
rm -f composer.lock
$FORGE_COMPOSER install --no-dev --no-interaction --prefer-dist --optimize-autoloader

# The theme assets. Only `theme/dist/` is served.
# --prefer-online: the npm cache of the server can hold a package index from a
# deploy that ran before the release reached npm, and would not find the new
# Vite plugin for about five minutes.
npm install --no-audit --no-fund --prefer-online
npm run build
rm -rf node_modules

# WP-CLI, at the version and with the checksum of docker/wordpress/Dockerfile.
# The demo does not require it with Composer, and the server has none.
WP_CLI_VERSION=3.0.0
WP_CLI_SHA512=52bf45fa89a98f67573a182cad2752a70c116611ea23bc8b086cc34897cf2479f487146ddb211431980f09a9b3df79bb4e32715abed53f5a6b77b1957729f9c2
WP_CLI=.forge/wp-cli.phar

mkdir -p .forge
if ! echo "$WP_CLI_SHA512  $WP_CLI" | sha512sum -c --quiet - 2>/dev/null; then
  curl -fsSL --retry 5 --retry-all-errors --retry-delay 3 -o "$WP_CLI" \
    "https://github.com/wp-cli/wp-cli/releases/download/v${WP_CLI_VERSION}/wp-cli-${WP_CLI_VERSION}.phar"
  echo "$WP_CLI_SHA512  $WP_CLI" | sha512sum -c --quiet -
fi

# The Føhn page cache rules for nginx, included by production/nginx.conf. The
# file must exist before nginx.conf names it, so it is created empty first.
PAGE_CACHE_CONF=.forge/nginx-page-cache.conf
[ -e "$PAGE_CACHE_CONF" ] || : > "$PAGE_CACHE_CONF"

# The discovery cache of Føhn survives a deployment: clear it before WordPress
# starts, or the site starts with the classes of the previous deployment.
rm -rf web/wp-content/cache/foehn/discovery

# Reload PHP-FPM to clear the OPcache of the new code.
(
  flock -w 10 9 || exit 1
  echo 'Restarting FPM...'
  sudo -S service "$FORGE_PHP_FPM" reload
) 9>/tmp/fpmlock

# A new site has no database until it is imported by hand: nothing to run
# before it is there. `wp-cli.yml` sets `path: web/wp`.
if $FORGE_PHP "$WP_CLI" core is-installed --skip-plugins --quiet 2>/dev/null; then
  # The migrations of the release, then an empty page cache, then the release
  # gate. The real cron is the scheduled job of site.json: `wp-config.php`
  # turns the pseudo-cron off. It runs every 5 minutes and the database stays
  # between deploys, so the cron-heartbeat check of verify needs no cron pass
  # here.
  #
  # The cache is cleared because the pages of the previous release are wrong
  # for this one. `cache:warm --sync` renders the sitemap now, so the first
  # visitors after a deploy get cached pages. Queued, it would wait for the
  # next cron pass.
  # Writes only the security keys that .env does not set yet.
  $FORGE_PHP "$WP_CLI" foehn salts:generate --yes
  $FORGE_PHP "$WP_CLI" foehn migrate --force
  $FORGE_PHP "$WP_CLI" foehn cache:clear
  $FORGE_PHP "$WP_CLI" foehn cache:warm --sync
  $FORGE_PHP "$WP_CLI" foehn verify --profile=production

  # The page cache rules, from the configuration of this release, as the
  # `forge` user. `--skip-plugins`, so a plugin that fails does not cost the
  # rules, but not `--skip-themes`: Føhn lives in the theme, and without it the
  # `foehn` command does not exist. Only output with `foehn_bypass` is written:
  # anything else (an error, a warning) is empty rules, and the drop-in
  # `advanced-cache.php` serves the same files from PHP. Not fatal.
  rules=$($FORGE_PHP "$WP_CLI" --skip-plugins foehn cache:config --server=nginx 2>/dev/null) || rules=''
  if ! printf '%s' "$rules" | grep -q 'foehn_bypass'; then
    echo 'Page cache rules could not be generated: PHP serves the cache.'
    rules=''
  fi

  if [ -n "$rules" ]; then
    printf '%s\n' "$rules" > "$PAGE_CACHE_CONF.new"
  else
    : > "$PAGE_CACHE_CONF.new"
  fi

  if cmp -s "$PAGE_CACHE_CONF.new" "$PAGE_CACHE_CONF"; then
    rm "$PAGE_CACHE_CONF.new"
  else
    # Keep the previous file when nginx refuses the new one.
    cp "$PAGE_CACHE_CONF" "$PAGE_CACHE_CONF.previous"
    mv "$PAGE_CACHE_CONF.new" "$PAGE_CACHE_CONF"
    if sudo -n service nginx configtest >/dev/null 2>&1; then
      echo 'Reloading nginx...'
      sudo -S service nginx reload
    else
      echo 'nginx refuses the page cache rules: previous file restored.'
      mv "$PAGE_CACHE_CONF.previous" "$PAGE_CACHE_CONF"
    fi
    rm -f "$PAGE_CACHE_CONF.previous"
  fi
else
  echo 'Database not installed yet: migrations and verification wait for the import.'
fi
