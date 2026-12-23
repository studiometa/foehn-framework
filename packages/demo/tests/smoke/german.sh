#!/usr/bin/env bash
#
# Integration smoke test of the German translation of the demo, against a real WordPress.
#
# Run from packages/demo with a started ddev project, after `./database/restore.sh
# --no-translate` and tests/smoke/run.sh:
#
#     ./tests/smoke/german.sh
#
# German is a machine translation (theme/app/translation.config.php). This script runs
# the migrations, which add the language to a database from an older dump, then
# `wp foehn-translate run` with no time limit, then checks the result with requests. It
# is a separate script, and not a part of run.sh, because run.sh seeds the site again: the
# seeders must run on the site as the dump has it, and the translation changes the site.
#
# The model of the engine is in vendor/, from `composer install`. Without it, the run
# fails and so does this script.

set -euo pipefail

cd "$(dirname "$0")/../.."

fail() {
	printf '\n✗ %s\n' "$1" >&2
	exit 1
}

# See run.sh: `docker exec` is faster than `ddev exec`.
web_container="$(docker ps --filter "label=com.ddev.approot=$(pwd)" --filter label=com.docker.compose.service=web --format '{{.Names}}' 2>/dev/null | head -n1 || true)"
ddev() {
	if [ "$1" = exec ] && [ -n "$web_container" ]; then
		shift
		docker exec "$web_container" bash -c "$*"
	else
		command ddev "$@"
	fi
}

url="$(ddev exec 'cd /var/www/html && wp option get home' 2>/dev/null | tail -n1 | tr -d '\r' || true)"
[ -n "$url" ] || fail 'could not read the site URL — WordPress did not boot'

printf '→ %s\n' "$url"

# The state of the French site and the URLs, read as `key=value` lines.
state() {
	ddev exec 'cd /var/www/html && wp eval-file tests/smoke/german.php' 2>/dev/null | tr -d '\r' | grep -E '^[a-z-]+=' || true
}

value() {
	local line
	line="$(grep -m1 "^$1=" <<<"$2" || true)"
	printf '%s' "${line#*=}"
}

# The migrations add German to a dump that has English and French. On a site that has it,
# they change nothing.
migrate_output="$(ddev exec 'cd /var/www/html && wp foehn migrate' 2>&1)" ||
	fail "wp foehn migrate failed
$(printf '%s\n' "$migrate_output" | grep -v Deprecated | tail -12)"

languages="$(ddev exec 'cd /var/www/html && wp eval "echo implode(\",\", pll_languages_list());"' 2>/dev/null | tr -d '\r' | tail -n1)"
[ "$languages" = "en,fr,de" ] || fail "the languages of the site are '$languages', not en,fr,de"
printf '✓ the site has English, French and German\n'

before="$(state)"
[ -n "$(value french-hash "$before")" ] || fail "tests/smoke/german.php printed no state
$before"
[ "$(value german-posts "$before")" = "0" ] || fail "the site has German posts before the translation: it is not a clean site
$before"

# The whole demo. The run translates the strings, the terms, the options, the posts and the
# menus. The time is in the log of the job, because the model download and the translation
# are the long steps of this job.
started=$SECONDS
run_output="$(ddev exec 'cd /var/www/html && wp foehn-translate run --time-limit=0' 2>&1)" ||
	fail "wp foehn-translate run failed
$(printf '%s\n' "$run_output" | grep -v Deprecated | tail -20)"
printf '%s\n' "$run_output" | grep -v Deprecated | tail -12
printf '✓ wp foehn-translate run ended in %s s\n' "$((SECONDS - started))"

grep -qE '[1-9][0-9]* created' <<<"$run_output" || fail "the run created no translation
$(printf '%s\n' "$run_output" | grep -v Deprecated | tail -12)"
grep -qE ' 0 failed\.' <<<"$run_output" || fail "the run has a failure
$(printf '%s\n' "$run_output" | grep -v Deprecated | tail -20)"

after="$(state)"

# French is the translation of a person, and the run never changes it.
[ "$(value french-hash "$before")" = "$(value french-hash "$after")" ] || fail "the run changed the French content
  before: $(value french-hash "$before")
  after:  $(value french-hash "$after")"
[ "$(value french-machine "$after")" = "0" ] || fail "the run translated $(value french-machine "$after") French posts: French is the work of a person"
printf '✓ the French content did not change, and no French post is a machine translation\n'

german_posts="$(value german-posts "$after")"
[ "$german_posts" -ge 25 ] || fail "the site has $german_posts German posts, which is too few
$after"
[ "$(value german-machine "$after")" = "$german_posts" ] || fail "a German post is not a machine translation of Føhn
$after"
printf '✓ %s German posts, all from the machine\n' "$german_posts"

# A page cache from before the translation would answer without it.
ddev exec 'cd /var/www/html && wp foehn cache:clear' >/dev/null 2>&1 || true

# A page, its language and its notice. The notice is a paragraph with role="note" and the
# class of the banner: its German is a machine translation too, so only its absence in
# English and its presence in German are checked.
body="$(mktemp)"
trap 'rm -f "$body"' EXIT

notice_pattern='<p class="banner label label--ink" role="note">Diese[^<]*</p>'

get() {
	local status
	status="$(curl -sk -o "$body" -w '%{http_code}' "$1")"
	[ "$status" = "200" ] || fail "GET $1 returned HTTP $status
$(head -c 400 "$body")"
	if grep -qiE 'Fatal error|Uncaught|Parse error' "$body"; then
		fail "$1 contains a PHP error
$(grep -iE -m3 'Fatal error|Uncaught|Parse error' "$body" | head -c 400)"
	fi
}

get "$url/de/"
grep -q '<html[^>]* lang="de-DE"' "$body" || fail "/de/ is not lang=\"de-DE\"
$(grep -m1 '<html' "$body")"
printf '✓ /de/ answers 200 with lang="de-DE"\n'

get "$url/de/projects/"
grep -q '<html[^>]* lang="de-DE"' "$body" || fail "/de/projects/ is not lang=\"de-DE\""
grep -q 'class="index-row"' "$body" || fail "/de/projects/ lists no project"
grep -q 'role="note">Diese' "$body" && fail "/de/projects/ shows the notice of a machine translation, which only a page has"
printf '✓ /de/projects/ lists the German projects\n'

german_project="$(value german-project "$after")"
english_project="$(value english-project "$after")"
[ -n "$german_project" ] || fail "the project corridors has no German translation"
get "$german_project"
grep -q '<html[^>]* lang="de-DE"' "$body" || fail "$german_project is not lang=\"de-DE\""
grep -qE "$notice_pattern" "$body" || fail "$german_project has no notice that a machine translated it
$(grep -m3 'role="note"' "$body")"
grep -q 'This page was translated by a machine' "$body" && fail "the notice of $german_project is in English"
grep -q 'class="credit"' "$body" || fail "$german_project shows no photograph, so the gallery was not copied"
grep -q '<h1 class="title"' "$body" || fail "$german_project has no title"
printf '✓ a German project page has its notice, its title and its photographs\n'

# The notice is for a machine translation only.
get "$english_project"
grep -q 'translated by a machine' "$body" && fail "$english_project shows the notice, and it is the English source"
get "$url/fr/projects/couloirs/"
grep -q '<h1 class="title"[^>]*>Couloirs</h1>' "$body" || fail "the French project is not the one of a person: no title Couloirs"
grep -q 'traduite par une machine' "$body" && fail "a French page shows the notice of a machine translation"
printf '✓ the English and the French pages have no notice, and French keeps its human title\n'

# The run is complete: a second run has nothing to do.
second="$(ddev exec 'cd /var/www/html && wp foehn-translate run --time-limit=0' 2>&1)" ||
	fail "the second wp foehn-translate run failed
$(printf '%s\n' "$second" | grep -v Deprecated | tail -12)"
grep -q '0 created, 0 updated' <<<"$second" || fail "a second run translated again
$(printf '%s\n' "$second" | grep -v Deprecated | tail -12)"
[ "$(value french-hash "$(state)")" = "$(value french-hash "$before")" ] || fail "the second run changed the French content"
printf '✓ a second run has nothing to translate, and French is still the same\n'

# The warm-up reads the published sitemap, where Polylang lists the pages of every language.
# Føhn turns the sitemap and the page cache of the demo off outside production, so .env says
# production for this part. A page that answers from the cache, before any visit, was warmed.
env_backup="$(mktemp)"
cp .env "$env_backup"
restore_env() {
	ddev exec 'cd /var/www/html && wp foehn cache:clear' >/dev/null 2>&1 || true
	cat "$env_backup" >.env
	rm -f "$env_backup"
}
trap 'restore_env; rm -f "$body"' EXIT
sed -i 's/^WP_ENVIRONMENT_TYPE=.*/WP_ENVIRONMENT_TYPE=production/' .env
grep -qx 'WP_ENVIRONMENT_TYPE=production' .env || fail '.env has no WP_ENVIRONMENT_TYPE line'

ddev exec 'cd /var/www/html && wp foehn cache:clear' >/dev/null 2>&1 || fail 'cache:clear failed in production'
warm_output="$(ddev exec 'cd /var/www/html && wp foehn cache:warm --sync' 2>&1 | tr -d '\r')" ||
	fail "wp foehn cache:warm failed
$(printf '%s\n' "$warm_output" | grep -v Deprecated | tail -12)"

for page in "$english_project" "$url/fr/projects/couloirs/" "$german_project"; do
	headers="$(curl -sk -D- -o /dev/null "$page" | tr -d '\r')"
	grep -qix 'x-foehn-cache: HIT' <<<"$headers" || fail "cache:warm did not warm $page
$(printf '%s\n' "$warm_output" | grep -v Deprecated | tail -12)"
done
printf '✓ cache:warm warms the pages of every language: %s\n' "$(grep -o 'Warmed .*' <<<"$warm_output")"
