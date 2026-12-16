#!/usr/bin/env bash
#
# Mount the demo site: database, photographs, rewrite rules.
#
#     ./database/restore.sh
#     ./database/restore.sh --no-translate
#
# Run from packages/demo with ddev started. Takes a site that has WordPress
# installed and nothing else, and leaves it serving the portfolio.
#
# Three steps, because the site is in three places:
#
#   demo.sql.gz     posts, meta, options, menus — everything WordPress stores
#   media/          the photographs themselves, which the dump cannot carry
#                   because the demo offloads uploads to object storage
#   rewrite rules   never dumped, since they are derived from what is registered
#
# and the search indexes, which are files derived from the content.
#
# German is a machine translation (theme/app/translation.config.php), and it is in no
# dump. So the last step runs `wp foehn-translate run`, which translates the strings,
# the terms, the posts, the menus and the settings, and takes about 30 seconds the
# first time on a laptop, with the model of the engine in vendor/. The dump has English and French only, so `wp foehn migrate` adds the
# language first, as the deploy does. `--no-translate` skips both: CI does that, and
# tests the translation in its own step. A translation that fails does not fail the
# restore: the site works in English and in French, and the same command goes on from
# where it stopped.
#
# Whatever the URL of the site the dump came from, the site is served at whatever
# this ddev configuration answers on, so both `.env` and the database are moved onto
# it first.
#
# Without the dump it seeds from scratch instead with `wp foehn seed`, which runs
# the seeders in `theme/app/Seeders/`, produces the same site and takes longer.

set -euo pipefail

cd "$(dirname "$0")/.."

translate=1
for argument in "$@"; do
	case "$argument" in
	--no-translate) translate=0 ;;
	*)
		printf 'Unknown option: %s\nUsage: ./database/restore.sh [--no-translate]\n' "$argument" >&2
		exit 2
		;;
	esac
done

dump="database/demo.sql.gz"

fail() {
	printf '\n✗ %s\n' "$1" >&2
	exit 1
}

ddev describe >/dev/null 2>&1 || fail 'ddev is not running here — start it first'

# What this project is reachable at, which depends on its name and on the router
# domain — neither of which the repository can know. Only the container has it, and
# wp-cli prints a deprecation notice ahead of everything, hence the tail.
# shellcheck disable=SC2016  # the container expands it, not this shell
primary="$(ddev exec 'printf %s "$DDEV_PRIMARY_URL"' 2>/dev/null | tail -n1 | tr -d '\r')"
[ -n "$primary" ] || fail 'ddev did not report a DDEV_PRIMARY_URL'

# wp-config defines WP_HOME from .env and a constant beats the stored option, so the
# database alone cannot move the site. WP_SITEURL is written as ${WP_HOME}/wp and
# follows on its own.
[ -f .env ] || fail 'no .env here — copy .env.example first'

if ! grep -qx "WP_HOME=$primary" .env; then
	sed -i "s|^WP_HOME=.*|WP_HOME=$primary|" .env
	printf '✓ WP_HOME set to %s\n' "$primary"
fi

imported=0
if [ -f "$dump" ]; then
	imported=1
	printf '→ importing %s\n' "$dump"
	ddev import-db --file="$dump" >/dev/null
	printf '✓ database imported\n'

	# `wp foehn db:export` made the dump, and no password hash leaves an export. The
	# admin keeps its login, so it gets back the password of every ddev site.
	ddev exec 'cd /var/www/html && wp user update admin --user_pass=admin --skip-email' >/dev/null
	printf '✓ admin password set to admin\n'
else
	printf '→ no dump found, seeding from scratch\n'
	ddev exec 'cd /var/www/html && wp foehn seed'
fi

# A dump remembers the host it was taken on, and it is not this one unless the
# project happens to be configured the same way. Seeding from scratch builds against
# WP_HOME and leaves nothing to move, so this is a no-op there.
ddev exec 'cd /var/www/html && wp eval-file database/fix-urls.php'

# The bucket is not in the repository, so the originals are copied back to whatever
# path each attachment claims and the sub-sizes are rebuilt from them.
ddev exec 'cd /var/www/html && wp eval-file database/restore-media.php'

if [ "$translate" = 1 ]; then
	# A dump has the languages of the release that made it. The migrations of the
	# release add what is missing: German, and French for an older dump. A site seeded
	# from scratch has all of them already, so it needs no migration.
	if [ "$imported" = 1 ]; then
		ddev exec 'cd /var/www/html && wp foehn migrate' >/dev/null
		printf '✓ migrations run\n'
	fi

	printf '→ translating into German, which takes about 30 seconds the first time\n'
	started=$SECONDS
	# A failed translation is a warning. The site is complete in English and in French.
	# `run` translates the public post types. A testimonial is not public, so its own command follows.
	if ddev exec 'cd /var/www/html && wp foehn-translate run --time-limit=0 && wp foehn-translate content --post-type=testimonial'; then
		printf '✓ German translated in %s s\n' "$((SECONDS - started))"
	else
		printf '! the translation did not finish: run "ddev exec wp foehn-translate run" to go on\n' >&2
	fi
fi

# Registered rules do nothing until WordPress has flushed them once, and a freshly
# imported database has whatever the dump's site had.
ddev exec 'cd /var/www/html && wp foehn rewrite:flush' >/dev/null
printf '✓ rewrite rules flushed\n'

# The search indexes are files beside the web root, not in the database: an import
# saves no post, so nothing has indexed the content yet.
ddev exec 'cd /var/www/html && wp foehn-search reindex' >/dev/null
printf '✓ search indexes rebuilt\n'

url="$(ddev exec 'cd /var/www/html && wp option get home' 2>/dev/null | tail -n1 | tr -d '\r')"
printf '\n  %s\n' "$url"
