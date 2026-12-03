#!/usr/bin/env bash
# =============================================================================
# Forge deployment script of the demo (https://foehn-demo.ikko.dev).
#
# `forge deployments deploy --script-file config/forge/deploy.sh` uploads this
# file to Forge before it deploys. Change this file, never the script in the
# Forge interface.
#
# Forge runs it on studio-meta-prod-4 as the `forge` user, with the FORGE_*
# variables. The site is the `studiometa/foehn-demo` mirror of packages/demo, so
# the site root is the demo root.
# =============================================================================

set -eu

cd "$FORGE_SITE_PATH"

git pull origin "$FORGE_SITE_BRANCH"

# Generates `web/` (docroot, `wp-config.php`, the theme symlink) through
# studiometa/foehn-installer. No lockfile, as in the Dockerfile: the demo
# installs the release its composer.json pins and resolves the rest on the day.
$FORGE_COMPOSER install --no-dev --no-interaction --prefer-dist --optimize-autoloader

# The theme assets. Only `theme/dist/` is served.
npm install --no-audit --no-fund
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

# The discovery cache of Føhn survives a deployment: clear it before WordPress
# starts, or the site starts with the classes of the previous deployment.
rm -rf web/wp-content/cache/foehn/discovery

# Reload PHP-FPM to clear the OPcache of the new code.
(
  flock -w 10 9 || exit 1
  echo 'Restarting FPM...'
  sudo -S service "$FORGE_PHP_FPM" reload
) 9>/tmp/fpmlock

# The database comes from the Fly app and is imported by hand: nothing to run
# before it is there. `wp-cli.yml` sets `path: web/wp`.
if $FORGE_PHP "$WP_CLI" core is-installed --skip-plugins --quiet 2>/dev/null; then
  # The migrations of the release, then an empty page cache, then the release
  # gate. The real cron is the scheduled job of site.json: `wp-config.php`
  # turns the pseudo-cron off.
  $FORGE_PHP "$WP_CLI" foehn migrate --force
  $FORGE_PHP "$WP_CLI" foehn cache:clear
  $FORGE_PHP "$WP_CLI" foehn verify --profile=production
else
  echo 'Database not installed yet: migrations and verification wait for the import.'
fi
