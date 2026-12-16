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

# WP-CLI is a dependency of the demo (`wp-cli/wp-cli-bundle`), installed above.
WP_CLI=vendor/bin/wp

# The Føhn page cache rules for nginx, included by production/nginx.conf. The
# file must exist before nginx.conf names it, so it is created empty first.
PAGE_CACHE_CONF=.forge/nginx-page-cache.conf
[ -e "$PAGE_CACHE_CONF" ] || : > "$PAGE_CACHE_CONF"

# Reload PHP-FPM to clear the OPcache of the new code.
(
  flock -w 10 9 || exit 1
  echo 'Restarting FPM...'
  sudo -S service "$FORGE_PHP_FPM" reload
) 9>/tmp/fpmlock

# A new site has no database until it is imported by hand: nothing to run
# before it is there. Only status 1 means "not installed": any other failure,
# such as a database that does not answer, fails the deploy.
# `wp-cli.yml` sets `path: web/wp`.
installed=0
$FORGE_PHP "$WP_CLI" core is-installed --skip-plugins --quiet || installed=$?

case "$installed" in
0)
  # The Føhn steps of the release, in order: the security keys that .env does
  # not set yet, the database upgrade of WordPress, the migrations, the
  # discovery and page caches, then the release gate
  # (`verify --profile=production`). It stops at the first step that fails. The real cron is the scheduled job of site.json:
  # `wp-config.php` turns the pseudo-cron off. It runs every 5 minutes and the
  # database stays between deploys, so the cron-heartbeat check of verify
  # needs no cron pass here.
  #
  # The page cache is cleared because the pages of the previous release are
  # wrong for this one. `--warm` renders the sitemap now (`cache:warm --sync`),
  # so the first visitors after a deploy get cached pages.
  $FORGE_PHP "$WP_CLI" foehn deploy --warm

  # German is a machine translation of the English site: the migrations above
  # added the language, and this run translates the new and the changed content
  # (theme/app/translation.config.php). The model of the engine is in vendor/,
  # downloaded by studiometa/foehn-bergamot with `composer install`. A first run
  # takes about a minute, and a run after a small change takes seconds. The time
  # limit stops the run cleanly, and the daily job goes on from there. A translation
  # that fails is logged and never fails the deploy: the site works without it.
  #
  # `run` translates the public post types. A testimonial is not public, so its
  # own command follows.
  translation_status=0
  translation=$($FORGE_PHP "$WP_CLI" foehn-translate run --time-limit=600 2>&1) || translation_status=$?
  translation="$translation
$($FORGE_PHP "$WP_CLI" foehn-translate content --post-type=testimonial 2>&1)" || translation_status=$?
  printf '%s\n' "$translation"
  if [ "$translation_status" -ne 0 ]; then
    echo "The translation failed (status $translation_status): the deploy goes on." >&2
  fi

  # The pages that the run did not write, such as the English pages with their
  # language switcher, are in the page cache. Empty and warm it again, but only
  # when the run wrote something: a deploy with nothing to translate keeps the
  # cache that `foehn deploy --warm` just filled.
  if printf '%s' "$translation" | grep -Eq '[1-9][0-9]* (created|updated)'; then
    $FORGE_PHP "$WP_CLI" foehn cache:clear || echo 'The page cache could not be cleared after the translation.' >&2
    $FORGE_PHP "$WP_CLI" foehn cache:warm --sync || echo 'The page cache could not be warmed after the translation.' >&2
  fi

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
  ;;
1)
  echo 'Database not installed yet: migrations and verification wait for the import.'
  ;;
*)
  echo "wp core is-installed failed (status $installed)." >&2
  exit "$installed"
  ;;
esac
