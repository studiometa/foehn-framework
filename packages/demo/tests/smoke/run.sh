#!/usr/bin/env bash
#
# Integration smoke test for the demo theme against a real WordPress.
#
# Run from packages/demo with a started ddev project:
#
#     ./tests/smoke/run.sh
#
# The unit suites run against WordPress function stubs, so they stay green when a
# discovery registers nothing at all. This drives a real request instead.

set -euo pipefail

cd "$(dirname "$0")/../.."

fail() {
	printf '\n✗ %s\n' "$1" >&2
	exit 1
}

# `ddev exec` starts the ddev CLI on each call, which costs about 0.7 s more than
# `docker exec`. This script makes many calls, so `ddev exec` goes through `docker
# exec` on the web container of this project: same user, same working directory,
# same environment. When Docker does not find the container, `ddev exec` runs.
web_container="$(docker ps --filter "label=com.ddev.approot=$(pwd)" --filter label=com.docker.compose.service=web --format '{{.Names}}' 2>/dev/null | head -n1 || true)"
ddev() {
	if [ "$1" = exec ] && [ -n "$web_container" ]; then
		shift
		docker exec "$web_container" bash -c "$*"
	else
		command ddev "$@"
	fi
}

# `|| true` because a WordPress that cannot boot makes wp exit non-zero, and
# `set -o pipefail` would then end the run here with status 255 and no message —
# the fail below is what has something to say about it.
url="$(ddev exec 'cd /var/www/html && wp option get home' 2>/dev/null | tail -n1 | tr -d '\r' || true)"
[ -n "$url" ] || fail 'could not read the site URL — WordPress did not boot

$(ddev exec "cd /var/www/html && wp option get home" 2>&1 | grep -v Deprecated | tail -12)'

printf '→ %s\n' "$url"

# A warm page cache would answer every request below with HTML rendered before the
# change under test, so the run would pass on yesterday's page. The demo ships the
# cache production-only and .env.example says local, but an .env that drifted is
# exactly the sort of thing that makes a smoke suite lie.
ddev exec 'cd /var/www/html && wp foehn cache:clear' >/dev/null 2>&1 || true

body="$(mktemp)"
trap 'rm -f "$body"' EXIT

status="$(curl -sk -o "$body" -w '%{http_code}' "$url/")"

# A PHP fatal inside a template still returns 200 in some configurations, so the
# body is checked as well as the status.
[ "$status" = "200" ] || fail "homepage returned HTTP $status
$(head -c 800 "$body")"

if grep -qiE 'Fatal error|Uncaught|Parse error' "$body"; then
	fail "homepage contains a PHP error
$(grep -iE -m3 'Fatal error|Uncaught|Parse error' "$body" | head -c 800)"
fi

printf '✓ homepage returns 200 with no PHP error\n'

# That request found no cache and had to scan, so it should have written one. This
# is what removes the deploy step: composer install clears, the next request fills.
#
# The output is captured rather than piped into grep: `grep -q` closes the pipe on
# its first match, the writer takes SIGPIPE, and `set -o pipefail` then reports the
# whole pipeline as failed even though the match succeeded.
cache_status="$(ddev exec 'cd /var/www/html && wp foehn discovery:status' 2>/dev/null || true)"

# Every location: the framework, foehn-acf and the theme. Counted rather than named, so
# a package added to the demo does not make this a false failure.
grep -qE 'Locations cached: ([0-9]+)/\1$' <<<"$(tr -d '\r' <<<"$cache_status")" || fail "the request did not warm the discovery cache
$cache_status"

printf '✓ the request warmed the discovery cache\n'

# Uploads go to the RustFS service, so the assertions need something uploaded. The
# fixture is committed rather than fetched: a smoke test that needs the network to
# reach a stock photo site fails for reasons that have nothing to do with Føhn.
#
# WP-CLI prints PHP deprecations from its own phar on stdout, so --porcelain is only
# the last line. Stripping non-digits from the whole output instead splices the line
# number out of "on line 369" onto the front of the ID.
# `|| true` because a failed import matches nothing, grep exits 1, and `set -o
# pipefail` would end the run right here — with no message, since the fail below
# is what has something to say about it.
attachment="$(ddev exec 'cd /var/www/html && wp media import tests/smoke/fixtures/uploads-probe.jpg --title="Uploads probe" --porcelain' 2>/dev/null | tr -d '\r' | grep -xE '[0-9]+' | tail -n1 || true)"

[ -n "$attachment" ] || fail "could not import the uploads fixture

An upload that reaches no bucket fails here rather than landing on local disk,
because the plugin's stream wrapper is the uploads directory.

$(ddev exec 'cd /var/www/html && wp media import tests/smoke/fixtures/uploads-probe.jpg --porcelain' 2>&1 | grep -v 'Deprecated' | tail -12)"

printf '✓ an image imported into the media library (attachment %s)\n' "$attachment"

# The import queued a #[AsJob]: PlaceholderColorHooks dispatches MeasurePlaceholderColor
# on add_attachment, and the real cron runs it. Run here by hand, it stores the average
# colour of the image, which the lazy Figure shows before the file loads.
# shellcheck disable=SC2016  # the container expands it, not this shell
queued="$(ddev exec "cd /var/www/html && wp action-scheduler action list --hook=foehn/demo/jobs/measure_placeholder_color --status=pending --per_page=1000 --fields=args --format=json" 2>/dev/null | tr -d '\r' | tail -n1)"
grep -q "\"attachmentId\":$attachment}" <<<"$queued" || fail "the import did not queue the MeasurePlaceholderColor job
$queued"
ddev exec 'cd /var/www/html && wp action-scheduler run --hooks=foehn/demo/jobs/measure_placeholder_color' >/dev/null 2>&1 ||
	fail "the MeasurePlaceholderColor job did not run"
[ "$(ddev exec 'cd /var/www/html && wp action-scheduler action list --hook=foehn/demo/jobs/measure_placeholder_color --status=failed --format=count' 2>/dev/null | tr -d '\r' | tail -n1)" = "0" ] ||
	fail "a MeasurePlaceholderColor job failed: see Tools > Scheduled Actions"
color="$(ddev exec "cd /var/www/html && wp post meta get $attachment placeholder_color" 2>/dev/null | tr -d '\r' | tail -n1)"
grep -qxE '#[0-9a-f]{6}' <<<"$color" || fail "the MeasurePlaceholderColor job stored no colour for attachment $attachment: '$color'"
printf '✓ %s\n' "an upload queues a job that measures its placeholder colour ($color), and the job runs"

ddev exec "cd /var/www/html && wp eval-file tests/smoke/assertions.php $attachment" ||
	fail 'integration assertions failed'

# The framework's own WP-CLI commands come from the vendor package, and WP-CLI only
# builds a namespace once something asks for it — so the only honest check is to run
# one. `wp cli cmd-dump` cannot see them: it never loads WordPress.
ddev exec 'cd /var/www/html && wp foehn discovery:status' >/dev/null 2>&1 ||
	fail '`wp foehn discovery:status` did not run'

# Every page Føhn finds, with a signed request: the home page, the archives, one post
# of each post type, one term of each taxonomy, the 404 and search controllers, the
# rewrite rules and REST routes with no parameter. It fails on a status of 500 or more
# and on any warning PHP recorded. The pages above check what each one shows.
ddev exec 'cd /var/www/html && wp foehn smoke' || fail '`wp foehn smoke` found a page that fails'

printf '✓ wp foehn smoke: every page Føhn finds returns no server error and records no PHP error\n'

printf '✓ wp foehn commands are registered\n'

# AGENTS.md carries the block `wp foehn agents-md` writes, and the command reads it
# back: a block whose markers were edited away would be appended a second time.
grep -q '<!-- foehn:begin -->' AGENTS.md || fail "AGENTS.md has no block from wp foehn agents-md"
agents="$(ddev exec 'cd /var/www/html && wp foehn agents-md --dry-run' 2>/dev/null || true)"
case "$agents" in
*"Updated the Føhn block"* | *"current"*) ;;
*) fail "wp foehn agents-md does not find the block in AGENTS.md
$agents" ;;
esac
printf '✓ AGENTS.md carries the generated Føhn block\n'

# discovery:list is the only thing that can say what discovery found, so a run
# against stubs proves nothing about it. This asserts the whole path at once: the
# command is registered, the filter matches, the item is described and the
# attribute's arguments are read back off it.
listing="$(ddev exec 'cd /var/www/html && wp foehn discovery:list --discovery=PostType' 2>/dev/null || true)"

case "$listing" in
*"AsPostType(name: project"*) ;;
*) fail "wp foehn discovery:list did not describe the demo's post types
$listing" ;;
esac

case "$listing" in
*"Locations:"*"Demo\\"*) ;;
*) fail "wp foehn discovery:list did not report where it looked
$listing" ;;
esac

printf '✓ wp foehn discovery:list reports what was found, and from where\n'

# Plain permalinks bypass rewrite rules entirely, so a site using them answers
# /_health with a redirect and nothing about the rule is wrong. Asked first,
# because "301" on its own sends you looking in the wrong place.
permalinks="$(ddev exec 'cd /var/www/html && wp option get permalink_structure' 2>/dev/null | tail -n1 | tr -d '\r')"
[ -n "$permalinks" ] || fail 'this site uses plain permalinks, which bypass rewrite rules entirely'

# A rewrite rule only exists once WordPress has flushed the rules, which is the
# whole difficulty the flush hash exists for. Nothing about that is visible to
# the unit suite: it asserts what was registered, not what a URL answers.
health="$(curl -sk -w '\n%{http_code}' "$url/_health")"

case "$health" in
*'{"status":"ok"}'*200) ;;
*) fail "GET /_health did not reach the #[AsRewriteRule] handler

response:
$health

headers:
$(curl -skI "$url/_health" | head -12)

rewrite rules WordPress has stored:
$(ddev exec 'cd /var/www/html && wp rewrite list --match=/_health --fields=match,query' 2>&1 | tail -5)" ;;
esac

printf '✓ a rewrite rule answers its URL\n'

# A bucket that accepts writes and serves nothing is the expensive failure: the
# uploads look fine in the media library and every image on the site 404s. The
# assertions above prove the URL was written; only a request proves it resolves,
# and it has to come from out here rather than from the container, because that is
# where a browser stands. The whole path is exercised: nginx takes
# /wp-content/uploads/, proxies it to RustFS, and hands back the bytes.
image="$(ddev exec "cd /var/www/html && wp eval 'echo wp_get_attachment_url($attachment);'" 2>/dev/null | tr -d '\r' | tail -n1)"

served="$(curl -sk -o /dev/null -w '%{http_code} %{content_type}' "$image")"

case "$served" in
"200 image/jpeg") ;;
*) fail "uploads are not being served

    url:      $image
    response: $served

Either .ddev/nginx/uploads-proxy.conf is not mapping /wp-content/uploads/ to the
bucket, or RustFS is refusing the read: it ignores the public-read ACL the plugin
sets unless the bucket policy allows anonymous reads. See
tests/smoke/provision-bucket.php.

$(curl -sk "$image" | head -c 400)" ;;
esac

printf '✓ uploads are offloaded, and served from the site\x27s own domain\n'

# `X-Content-Type-Options: nosniff` on every response, once: nginx sends it at the
# server level (.ddev/nginx/security-headers.conf), the media and transform
# locations inherit it, and `fastcgi_hide_header` removes the copy that
# SecurityHeaders and GlideRoute send from PHP. Twice is "nosniff, nosniff".
assert_nosniff() {
	local headers
	headers="$(curl -sk -D- -o /dev/null "$1" | tr -d '\r')"
	[ "$(grep -ci '^x-content-type-options:' <<<"$headers")" = "1" ] &&
		grep -qi '^x-content-type-options: nosniff$' <<<"$headers" ||
		fail "$2 does not have X-Content-Type-Options: nosniff once

    url: $1

$headers"
}

assert_nosniff "$image" "a media"
assert_nosniff "${image%/*}/smoke-missing-$RANDOM.jpg" "the 404 of a missing media"
printf '✓ %s\n' "a media and its 404 send nosniff once"

# The demo is a site before it is a fixture, so its four pages are checked as pages:
# each must answer 200 and carry the thing that makes it that page. A template that
# renders an empty shell still returns 200, which is why each grep is for content.
check_page() {
	local path="$1" needle="$2" label="$3"
	local body status

	body="$(mktemp)"
	status="$(curl -sk -o "$body" -w '%{http_code}' "$url$path")"

	[ "$status" = "200" ] || {
		rm -f "$body"
		fail "GET $path returned HTTP $status"
	}

	grep -q "$needle" "$body" || {
		local head
		head="$(head -c 400 "$body")"
		rm -f "$body"
		fail "$path rendered without $label

$head"
	}

	rm -f "$body"
	printf '✓ %s\n' "$label"
}

check_page "/" "card__title" "the homepage lists a selection of projects"
check_page "/" "All 6 series, " "the homepage counts the series with Project::count()"
if curl -sk "$url/" | grep -q 'global-styles-inline-css'; then
	fail "the homepage prints the theme.json global styles DisableGlobalStyles removes"
fi
printf '✓ %s\n' "DisableGlobalStyles removes the global styles of a theme with no theme.json"
# CleanContent strips the type from an archive title.
check_page "/category/notes/" '<h1 class="title"[^>]*>Notes</h1>' "CleanContent removes the Category: prefix from an archive title"

# nosniff once on a page, a page that PHP renders, and a static file that nginx
# serves from disk.
assert_nosniff "$url/" "the homepage"
assert_nosniff "$url/smoke-missing-page-$RANDOM/" "a 404 page that PHP renders"
stylesheet="$url/wp/wp-includes/blocks/paragraph/style.min.css"
[ "$(curl -sk -o /dev/null -w '%{http_code}' "$stylesheet")" = "200" ] || fail "no static file at $stylesheet"
assert_nosniff "$stylesheet" "a static file"
printf '✓ %s\n' "a page, a 404 page and a static file send nosniff once"

# SecurityHeaders sends its other headers on every page PHP renders.
home_headers="$(curl -sk -D- -o /dev/null "$url/" | tr -d '\r')"
grep -qi '^permissions-policy: ' <<<"$home_headers" || fail "the homepage has no Permissions-Policy header from SecurityHeaders"
printf '✓ %s\n' "SecurityHeaders sends its headers"

# AssetHooks preloads the one font file of the stylesheet, Inter in its latin subset.
# WordPress prints the preload in <head> before the stylesheet, so the browser starts
# the download of the font with the stylesheet, not after it has read the @font-face.
home_head="$(curl -sk "$url/")"
home_head="${home_head%%</head>*}"
font_preloads="$(grep -oE "<link rel='preload' [^>]*as='font'[^>]*>" <<<"$home_head" || true)"
[ "$(grep -c . <<<"$font_preloads")" = "1" ] || fail "the homepage does not preload exactly one font
$font_preloads"
grep -qE "^<link rel='preload' href='[^']*/inter-latin-wght-normal-[^'/]*\.woff2' as='font' type='font/woff2' crossorigin='anonymous' />$" <<<"$font_preloads" ||
	fail "the font preload of the homepage is not the woff2 of Inter, with crossorigin
$font_preloads"
stylesheet="id='demo-styles-style-css'"
[[ "$home_head" == *"$stylesheet"* ]] || fail "the homepage has no demo-styles stylesheet in <head>"
[[ "${home_head%%"$stylesheet"*}" == *"$font_preloads"* ]] || fail "the homepage preloads its font after the stylesheet"
printf '✓ %s\n' "the homepage preloads its font in <head>, before the stylesheet"

# RestApiAuth hides the user list from visitors, and only that list.
users_status="$(curl -sk -o /dev/null -w '%{http_code}' "$url/wp-json/wp/v2/users")"
[ "$users_status" = "404" ] || fail "GET /wp-json/wp/v2/users answered a visitor with HTTP $users_status, not 404"
printf '✓ %s\n' "RestApiAuth removes the users route for a visitor"

# The footer prints Env::get(), the environment that also picks foehn.local.config.php.
check_page "/" '>Environment: local<' "the footer prints the environment"
# SettingsSeeder turns the banner on, so the public demo says it is one.
check_page "/" 'class="banner' "the banner from the theme settings is on every page"

# Polylang: English, the default language, and French under /fr/. The header prints
# the languages() switcher, one link for each language, with no line breaks here.
switcher() {
	curl -sk "$url$1" | tr -s '[:space:]' ' ' | sed 's/.*<nav class="site-header__languages"//; s/<\/nav>.*//'
}

home_switcher="$(switcher /)"
grep -qF "href=\"$url/\" hreflang=\"en\" lang=\"en\" aria-current=\"true\"" <<<"$home_switcher" ||
	fail "the switcher of the homepage does not mark English as the current language
$home_switcher"
grep -qF "href=\"$url/fr/\" hreflang=\"fr\"" <<<"$home_switcher" ||
	fail "the switcher of the homepage does not link its French translation at /fr/
$home_switcher"
printf '✓ %s\n' "the language switcher of the homepage links its French translation"

french_switcher="$(switcher /fr/)"
grep -qF "href=\"$url/fr/\" hreflang=\"fr\" lang=\"fr\" aria-current=\"true\"" <<<"$french_switcher" ||
	fail "the switcher of /fr/ does not mark French as the current language
$french_switcher"
grep -qF "href=\"$url/\" hreflang=\"en\"" <<<"$french_switcher" ||
	fail "the switcher of /fr/ does not link the English homepage
$french_switcher"
printf '✓ %s\n' "the language switcher of /fr/ links the English homepage"

# Every page has a French translation, which the switcher links: À propos for About.
about_switcher="$(switcher /about/)"
grep -qF "href=\"$url/fr/a-propos/\" hreflang=\"fr\"" <<<"$about_switcher" ||
	fail "the switcher of the About page does not link its French translation
$about_switcher"
printf '✓ %s\n' "the language switcher of the About page links its French translation"

propos_switcher="$(switcher /fr/a-propos/)"
grep -qF "href=\"$url/about/\" hreflang=\"en\"" <<<"$propos_switcher" ||
	fail "the switcher of the French About page does not link the English one
$propos_switcher"

# The switcher stays on the same page in the other language on the pages that are not a
# post: the post type archives and the posts page. Every published page of the demo has
# a French translation, so the hidden link of an untranslated page is tested in the
# framework smoke suite of the starter, not here.
expect_switcher() {
	local links
	links="$(switcher "$1")"
	grep -qF "href=\"$url$2\" hreflang=\"$3\"" <<<"$links" ||
		fail "the switcher of $1 does not link $2 in $3
$links"
	printf '✓ %s\n' "the language switcher of $1 links $2"
}
expect_switcher /projects/ /fr/projects/ fr
expect_switcher /fr/projects/ /projects/ en
expect_switcher /venues/ /fr/venues/ fr
expect_switcher /fr/venues/ /venues/ en
expect_switcher /journal/ /fr/carnet/ fr
expect_switcher /projects/corridors/ /fr/projects/couloirs/ fr
expect_switcher /fr/projects/couloirs/ /projects/corridors/ en

check_page "/fr/a-propos/" 'class="hero hero--small' "the French About page opens with the hero block"
check_page "/fr/a-propos/" 'Commander une série' "the French About page holds the commission pattern in French"

# The French menus, with French labels and French URLs, and the theme strings in French.
check_page "/fr/" '>Projets<' "the French header menu has French labels"
check_page "/fr/" "href=\"$url/fr/venues/\"" "the French menu links the venue locator under /fr/"
check_page "/fr/" '>Lieux<' "the French menu labels the venue locator Lieux"
check_page "/fr/" 'Les 6 séries, ' "/fr/ prints the theme strings in French"
check_page "/fr/" 'Photographie d’architecture' "/fr/ shows the French tagline"
check_page "/fr/projects/couloirs/" 'Photographié avec' "a French project prints its facts in French"
check_page "/fr/projects/couloirs/" 'Lire la critique' "a French project shows its French press quote"
check_page "/fr/venues/" 'Du mardi au samedi' "the French venue locator lists the French venues"
# The strings of studiometa/foehn-places, in the French translation the package ships.
check_page "/fr/venues/" '8 lieux' "the French venue locator counts the venues in French"
check_page "/fr/venues/" '^ *Liste *$' "the French venue locator labels the list view Liste"
check_page "/fr/venues/" '^ *Carte *$' "the French venue locator labels the map view Carte"
check_page "/venues/" '8 places' "the English venue locator keeps the English strings"
check_page "/fr/carnet/" 'Notes sur Couloirs' "the French posts page lists the French journal"

# The banner text is a translatable setting: demo_banner_text_fr on /fr/.
check_page "/" 'A demonstration of the Føhn framework' "the homepage shows the English banner text"
check_page "/fr/" 'Une démonstration du framework Føhn' "/fr/ shows the French banner text of the translatable setting"
check_page "/projects/" "index-row__title" "the projects index lists the series"
check_page "/projects/page/2/" "<html" "project pagination keeps a full-page fallback"
# /projects/series/<slug>/ was taken by the rule WordPress adds for the attachments
# of a project, so a series archive was a 404. It lives at /series/<slug>/ now.
check_page "/series/architecture/" "index-row__title" "a series archive lists its projects"
check_page "/project-tags/commission/" "index-row__title" "a project tag archive lists its projects"
# video_embed() turns the watch URL in the `film` meta into a no-cookie embed.
check_page "/projects/editions/" 'src="https://www.youtube-nocookie.com/embed/aqz-KE-bpKQ' "a project's film is embedded with video_embed()"
check_page "/projects/corridors/" "plate--" "a project page shows its photographs"
# The theme's own js-toolkit components are mounted by file name, from app.js.
check_page "/projects/corridors/" 'data-component="CopyLink"' "a project page mounts a component of the theme"
check_page "/projects/corridors/" 'href="https://example.com/contrejour/corridors"' "a project page shows its press quote from the ACF field group"
check_page "/about/" "prose" "the about page renders its copy"
# The blocks, the binding and the pattern are only worth registering if a visitor
# sees them: PageSeeder writes the About page as block markup.
# No closing quote: the block supports add their classes after the template's own.
check_page "/about/" 'class="hero hero--small' "the about page opens with the hero block"
check_page "/about/" 'callout callout--success' "the about page holds the commission pattern, callout included"
check_page "/about/" 'minute read' "the reading-time binding computes its value on the about page"
check_page "/projects/corridors/" '<p class="wp-block-paragraph">Hasselblad 500C/M' "core/post-meta binds the camera meta in a project's content"
# The fields of the "Fields" meta box, one for each control, as ProjectSeeder saves them.
check_page "/projects/corridors/" '<span>Medium format film</span>' "a project page prints the label of its format select"
check_page "/projects/corridors/" 'Prints: Atelier Lumière<br />' "a project page prints its credits textarea, line by line"
check_page "/projects/corridors/" 'href="mailto:prints@example.com"' "a project page links the email of its prints"
check_page "/projects/corridors/" 'href="tel:+33388000001"' "a project page links the phone of its prints"
if curl -sk "$url/projects/silhouettes/" | grep -q 'href="mailto:prints@example.com"'; then
	fail "/projects/silhouettes/ links the prints email, but its prints checkbox is off"
fi
printf '✓ %s\n' "a project without the prints checkbox prints no contact"
# The footer links every page to it, so a missing page is a 404 on every page.
check_page "/legal/" "Unsplash licence" "the legal page the footer links to exists"

# The venue locator. Without JavaScript the archive is a searchable, filterable list:
# a GET form, the facets, and the server-rendered result.
check_page "/" "href=\"$url/venues/\"" "the header menu links the venue locator"
check_page "/venues/" 'id="place-search"' "the venue locator renders its search form"
check_page "/venues/" 'name="place_type\[\]"' "the venue locator renders the place_type facet"
check_page "/venues/" 'name="venue_region\[\]"' "the venue locator renders the project facet"
check_page "/venues/" 'id="foehn-section-place-results"' "the venue results are a section"
check_page "/venues/?q=lyon" "Halle aux photographies" "a text search finds a venue by its city"
check_page "/venues/?near=45.764,4.8357&radius=10" "places-item__distance" "a radius search shows distances"
check_page "/venues/" "places-item__hours" "the theme override of PlaceItem shows the project field"
check_page "/venues/?view=map" "places-map" "the map view renders the map shell, or its unavailable state"
# The Fetch elements add the section selection to their own destination with `params`,
# never with a `src` that would carry one page's path into every history entry.
check_page "/venues/" 'data-option-params="{&quot;foehn_sections&quot;:&quot;place-filters,place-summary,place-results,place-pagination&quot;}"' "the venue locator requests its sections through params"
check_page "/venues/?q=lyon&foehn_sections=place-filters,place-summary,place-results,place-pagination" 'data-foehn-section="place-pagination"' "a section request answers the four place sections"

# A request that breaks the contract answers 400, for the page and for its sections.
for path in "/venues/?view=globe" "/venues/?place_type=unknown" "/venues/?view=globe&foehn_sections=place-results"; do
	status="$(curl -sk -o /dev/null -w '%{http_code}' "$url$path")"
	[ "$status" = "400" ] || fail "GET $path returned HTTP $status, not 400"
done
printf '✓ %s\n' "an invalid venue search answers 400, page and sections"

# The search (studiometa/foehn-search). The indexes are files, not in the database
# dump: rebuild them, as restore.sh and the image entrypoint do.
reindex="$(ddev exec 'cd /var/www/html && wp foehn-search reindex' 2>&1 | tr -d '\r' || true)"
grep -q 'Search indexes rebuilt\.' <<<"$reindex" || fail "wp foehn-search reindex did not rebuild the indexes
$(grep -v Deprecated <<<"$reindex" | tail -8)"
printf '✓ %s\n' "wp foehn-search reindex rebuilds the indexes"

# A typo still finds the series, and the page groups the results by post type.
check_page "/?s=coridors" '<span class="index-row__title">Corridors</span>' "a search with a typo finds the project"
check_page "/?s=coridors" 'id="search-group-project"' "the search page groups the results by post type"
check_page "/?s=coridors" 'search-group__all" href="[^"]*post_type=project' "a group links to all its results"
# ProjectDocument adds the client of a series to its document.
check_page "/?s=grille" '<span class="index-row__title">Objects</span>' "a search finds a project by its client"
# ... and its location: "Basel" is in no title, excerpt or content.
check_page "/?s=basel" '<span class="index-row__title">Corridors</span>' "a search finds a project by its location"

# PlaceDocument puts the venues in the index. A typo finds the galleries, through the
# title and the venue type, and the page shows them in a group of their own.
check_page "/?s=galery" '<span class="index-row__title">Galerie du Jour</span>' "a search with a typo finds a venue"
check_page "/?s=galery" 'id="search-group-place"' "the search page groups the venues"
check_page "/?s=galery" 'search-group__all" href="[^"]*post_type=place' "the venue group links to all the venues found"
# Each language searches its own venues: only the French venue in Berlin has the
# country "Allemagne".
check_page "/fr/?s=allemagne" 'href="[^"]*/fotobuch-berlin-fr/"' "the French search finds the French venue by its country"
if curl -sk "$url/?s=allemagne" | grep -q '<span class="index-row__title">Fotobuch Berlin</span>'; then
	fail "the English search finds a venue by its French country"
fi
printf '✓ %s\n' "the English search does not find a venue by its French country"
# The text search of the venue locator reads the same index: a typo finds the galleries.
check_page "/venues/?q=galery" 'Galerie du Jour' "a text search of the venue locator with a typo finds the venue"

# PageDocument keeps the Home and Journal listings out of the index, and only them:
# About mentions Water Journal, so it is still found.
pages="$(curl -sk "$url/?s=journal&post_type=page")"
grep -q '<span class="index-row__title">About</span>' <<<"$pages" || fail "a search for journal does not find the About page"
if grep -q '<span class="index-row__title">Journal</span>' <<<"$pages"; then
	fail "the Journal listing page is in the search index"
fi
printf '✓ %s\n' "the listing pages stay out of the search index"

# The post type facet keeps the journal post and drops the project of the same name.
facet="$(curl -sk "$url/?s=corridors&post_type=post")"
grep -q '<span class="index-row__title">Notes on Corridors</span>' <<<"$facet" ||
	fail "the post type facet lost the journal post"
if grep -q '<span class="index-row__title">Corridors</span>' <<<"$facet"; then
	fail "the post type facet kept a project in the journal results"
fi
grep -q '<span aria-current="true">Posts (' <<<"$facet" || fail "the post type facet does not mark the current type"
printf '✓ %s\n' "the post type facet filters the results"

# The suggestions of the search field, from the REST endpoint of the package.
suggestions="$(curl -sk "$url/wp-json/foehn-search/v1/suggestions?q=coridors")"
grep -q '"title":"Corridors"' <<<"$suggestions" || fail "the suggestions endpoint did not suggest Corridors
$(head -c 400 <<<"$suggestions")"
printf '✓ %s\n' "the suggestions endpoint suggests a project from a typo"
check_page "/" 'data-component="SearchSuggestions"' "the header search field mounts the suggestions"
# The suggestions of the venue locator: venues only. "Corridors" is a project, so the
# same query limited to the venues does not suggest it.
venues="$(curl -sk "$url/wp-json/foehn-search/v1/suggestions?q=galery&post_type=place&lang=en")"
grep -q '"title":"Galerie du Jour"' <<<"$venues" || fail "the venue suggestions did not suggest Galerie du Jour
$(head -c 400 <<<"$venues")"
projects="$(curl -sk "$url/wp-json/foehn-search/v1/suggestions?q=coridors&post_type=place&lang=en")"
if grep -o '"type":"[^"]*"' <<<"$venues" | grep -v '"type":"place"' >/dev/null || grep -q '"title"' <<<"$projects"; then
	fail "the venue suggestions hold a post that is not a venue"
fi
printf '✓ %s\n' "the suggestions endpoint suggests the venues only with post_type=place"
status="$(curl -sk -o /dev/null -w '%{http_code}' "$url/wp-json/foehn-search/v1/suggestions?q=a&post_type=attachment")"
[ "$status" = "400" ] || fail "the suggestions endpoint answered HTTP $status, not 400, to a post type that is not searchable"
printf '✓ %s\n' "the suggestions endpoint answers 400 to a post type that is not searchable"
check_page "/venues/" 'data-component="SearchSuggestions" data-option-endpoint="[^"]*post_type=place&#038;lang=en"' "the venue locator field mounts the venue suggestions"

# The journal is where the content blocks are seen. Each needle is the block's own
# markup, so a block that rendered nothing fails here.
check_page "/notes-on-corridors/" 'data-wp-interactive="theme/contact-sheet"' "a journal post holds the interactive contact sheet"
check_page "/notes-on-corridors/" "data-wp-context=" "the contact sheet carries its per-instance context"
# No seeder writes the photo licence: its block hook inserts it after the contact sheet.
check_page "/notes-on-corridors/" 'class="photo-licence' "a block hook inserts the photo licence after the contact sheet"
check_page "/notes-on-corridors/" 'class="facts__row' "a journal post holds a facts block with its fact rows"
check_page "/notes-on-corridors/" 'class="related-projects' "a journal post links projects picked with a posts control"
check_page "/editions-press-kit/" '\.pdf" download' "a journal post links the PDF picked with a file control"
# ContentImageHooks rewrites the srcset of an image in content to transformer URLs.
check_page "/notes-on-corridors/" 'srcset="[^"]*/_image/' "an image in content gets its srcset from the transformer"
check_page "/journal/" "Notes on Corridors" "the posts page lists the journal"
check_page "/category/notes/" "index-row__title" "the category archive lists the journal"
check_page "/tag/film/" "index-row__title" "a tag archive lists its posts"
check_page "/studio-contact-sheets/" 'name="post_password"' "the seeded protected post asks for its password"

# The contact sheet only works if its module can import the Interactivity API, which
# WordPress maps only for a declared dependency.
grep -q '"@wordpress/interactivity"' <<<"$(curl -sk "$url/notes-on-corridors/")" ||
	fail "the contact sheet's view module cannot import @wordpress/interactivity: it is not in the import map"
printf '✓ %s\n' "the import map gives the contact sheet the Interactivity API"

# A password-protected post has to answer with WordPress's password form and with
# nothing the password guards. Both controllers send it to pages/password, which
# the demo did not ship, so either one threw "Failed to render template" and
# answered 500. The template must not print `post.content` either: Timber prints
# it in full, password or not.
check_protected() {
	local type="$1" id link status

	id="$(ddev exec "cd /var/www/html && wp post create --post_type=$type --post_status=publish --post_title='Protected $type' --post_password=smoke --post_content=protected-content-marker --porcelain" 2>/dev/null | tr -d '\r' | grep -xE '[0-9]+' | tail -n1 || true)"
	[ -n "$id" ] || fail "could not create a password-protected $type"

	link="$(ddev exec "cd /var/www/html && wp eval 'echo get_permalink($id);'" 2>/dev/null | tr -d '\r' | tail -n1)"
	status="$(curl -sk -o "$body" -w '%{http_code}' "$link")"

	# Removed before any check can fail, so the second run in CI starts from the
	# same site, and the restored dump keeps no trace of the test.
	ddev exec "cd /var/www/html && wp post delete $id --force" >/dev/null 2>&1 || true

	[ "$status" = "200" ] || fail "a password-protected $type returned HTTP $status
$(grep -iE -m3 'Fatal error|Uncaught' "$body" | head -c 800)"

	grep -q 'name="post_password"' "$body" || fail "a password-protected $type rendered without the password form
$(head -c 400 "$body")"

	if grep -q 'protected-content-marker' "$body"; then
		fail "a password-protected $type printed the content its password guards"
	fi

	printf '✓ a password-protected %s shows the password form and nothing else\n' "$type"
}

check_protected post
check_protected page

# #[AsRestRoute]: a public list, and a route whose own permission method refuses a
# visitor. The list goes through Project::query(), so it is also the end-to-end check
# that the builder returns a list.
projects_json="$(curl -sk "$url/wp-json/demo/v1/projects")"
[ "$(grep -o '"id":' <<<"$projects_json" | wc -l | tr -d ' ')" = "6" ] ||
	fail "GET /wp-json/demo/v1/projects did not list the six projects
$(head -c 400 <<<"$projects_json")"
# One language at a time: the default one, or the one of ?lang=.
grep -q '"title":"Couloirs"' <<<"$projects_json" && fail "the projects route lists French projects without ?lang=fr"
french_json="$(curl -sk "$url/wp-json/demo/v1/projects?lang=fr")"
[ "$(grep -o '"id":' <<<"$french_json" | wc -l | tr -d ' ')" = "6" ] && grep -q '"title":"Couloirs"' <<<"$french_json" ||
	fail "GET /wp-json/demo/v1/projects?lang=fr did not list the six French projects
$(head -c 400 <<<"$french_json")"
grep -q '"year":2024' <<<"$projects_json" || fail "the projects route does not give each project its year"
drafts_status="$(curl -sk -o /dev/null -w '%{http_code}' "$url/wp-json/demo/v1/projects/drafts")"
[ "$drafts_status" = "401" ] || fail "the drafts route answered a visitor with HTTP $drafts_status, not 401"
printf '✓ %s\n' "the REST routes answer, the public one to everyone and the drafts one to editors only"

home="$(curl -sk "$url/")"
grep -q 'data-foehn-lazy-section' <<<"$home" || fail "the homepage does not demonstrate a lazy section"
grep -q 'data-option-src="/?foehn_sections=testimonials"' <<<"$home" || fail "the lazy testimonial section has no section request URL"

testimonials_section="$(curl -sk "$url/?foehn_sections=testimonials")"
grep -q 'id="foehn-section-testimonials"' <<<"$testimonials_section" || fail "the testimonial section request returned no wrapper"
grep -q '>Words<' <<<"$testimonials_section" || fail "the testimonial section request returned no testimonials"
grep -q 'Rated 5 out of 5' <<<"$testimonials_section" || fail "the testimonial section does not show the rating meta"
printf '✓ %s\n' "the homepage lazy-loads its testimonial section"

projects_index="$(curl -sk "$url/projects/")"
grep -q 'data-component="Fetch"' <<<"$projects_index" || fail "project pagination does not use the base Fetch component"
grep -q 'data-option-history' <<<"$projects_index" || fail "project pagination does not put the page it fetched in the URL"

# Spelled out in full rather than matched loosely, because the selection *is* the cache
# key: a name added or dropped here is a different file, and a reader that disagrees about
# which one silently misses.
#
# In `params`, not in `src`: `Fetch` replays a `src` as it is on back and forward, so a
# `src` built from the link would load this page again instead of the restored one.
grep -q 'data-option-params="{&quot;foehn_sections&quot;:&quot;project-count,project-index&quot;}"' <<<"$projects_index" ||
	fail "project pagination does not ask for the count and the index through params"
grep -q 'href="[^"]*/projects/page/2/"' <<<"$projects_index" ||
	fail "project pagination does not link to the clean URL of page two"

# The filter form is a section too, and it asks for itself: its facet counts, its dead-end
# options, its ticked boxes and its Reset link are all answers to the current URL that only
# the server can give.
grep -q 'data-option-params="{&quot;foehn_sections&quot;:&quot;project-count,project-filters,project-index&quot;}"' <<<"$projects_index" ||
	fail "the filter form does not request its own section alongside the count and the index"
grep -q 'id="foehn-section-project-filters"' <<<"$projects_index" || fail "the filter form is not a section"
# `morph` is load-bearing, not cosmetic. The default `replace` calls replaceWith, which
# would destroy the form node the visitor is using on every change — taking focus to
# <body>, and taking with it the Fetch instance running the request.
grep -q 'data-option-mode="morph"' <<<"$projects_index" || fail "the filter form would be replaced rather than morphed, which loses focus mid-interaction"

project_section="$(curl -sk "$url/projects/page/2/?foehn_sections=project-count,project-index")"
grep -q 'id="foehn-section-project-index"' <<<"$project_section" || fail "the page-two section request returned no project index wrapper"
grep -q 'id="foehn-section-project-count"' <<<"$project_section" || fail "the page-two section request returned no count wrapper, so the count would go stale on paging"
grep -q '<html' <<<"$project_section" && fail "the page-two section request returned a full page"
# The links of a section response are page URLs: the link a visitor without JavaScript
# follows, and the one `history` pushes.
grep -qE 'href="[^"]*foehn_sections=' <<<"$project_section" && fail "pagination inside a section response retained the section control parameter in its fallback URL"
printf '✓ %s\n' "project pagination fetches a section URL and gets a fragment back"

# Load more on the journal: the section of page two replaces the slot that the link of
# page one is in, so the list grows and the link moves on in one `replace` swap.
journal="$(curl -sk "$url/journal/")"
if grep -q 'class="load-more__link"' <<<"$journal"; then
	grep -q 'id="archive-posts-after-1"' <<<"$journal" || fail "the journal has a load more link and no slot for page two"
	grep -q 'data-option-selector="#archive-posts-after-1"' <<<"$journal" || fail "the load more link does not replace its own slot"
	journal_section="$(curl -sk "$url/journal/page/2/?foehn_sections=archive-posts")"
	grep -q 'id="archive-posts-after-1"' <<<"$journal_section" || fail "the section of page two is not wrapped in the slot of page one"
	grep -qE 'href="[^"]*foehn_sections=' <<<"$journal_section" && fail "the section of page two links to a section URL"
	printf '✓ %s\n' "the journal loads its next page into the slot of the load more link"
fi

# The form rendered for two different URLs, which is the whole reason it is a section.
filtered_form="$(curl -sk "$url/projects/?project_category%5B%5D=still-life&foehn_sections=project-filters" | tr '\n' ' ')"
grep -qE 'value="still-life" +checked' <<<"$filtered_form" || fail "the filter form does not reflect the filter it was asked to render"
grep -q 'filters__count' <<<"$filtered_form" || fail "the filter form renders no facet counts"
grep -q 'Reset' <<<"$filtered_form" || fail "the filter form offers no way out of a filter"

bare_form="$(curl -sk "$url/projects/?foehn_sections=project-filters" | tr '\n' ' ')"
grep -qE 'value="still-life" +checked' <<<"$bare_form" && fail "the filter form shows a filter the URL did not ask for"
grep -q 'Reset' <<<"$bare_form" && fail "the filter form offers a reset on an unfiltered archive, so it is not tracking the query"
printf '✓ %s\n' "the filter form is a section the server re-renders for the current URL"

# An active series is a chip whose link removes it and keeps the other one.
two_series="$(curl -sk "$url/projects/?project_category%5B%5D=still-life&project_category%5B%5D=portrait&foehn_sections=project-filters")"
grep -q 'class="filters__chip" href="/projects/?project_category=portrait"' <<<"$two_series" ||
	fail "an active filter chip does not link to the archive without its own series"
grep -q 'filters__chip' <<<"$bare_form" && fail "the unfiltered archive shows active filter chips"
printf '✓ %s\n' "query_url_toggle() builds a chip that removes one active series"

# The print request form posts to its own section. A POST from the page itself runs the
# controller and answers the section; a POST from another origin gets 403 before it runs.
project_page="$(curl -sk "$url/projects/corridors/")"
grep -q 'data-option-src="/projects/corridors/?foehn_sections=print-request"' <<<"$project_page" ||
	fail "the print request form does not post to its own section"
print_sent="$(curl -sk -H "Origin: $url" -H 'Sec-Fetch-Site: same-origin' --data-urlencode 'name=Ada' --data-urlencode 'email=ada@example.com' "$url/projects/corridors/?foehn_sections=print-request")"
grep -q 'id="foehn-section-print-request"' <<<"$print_sent" && grep -q 'print-request__sent' <<<"$print_sent" ||
	fail "a same-origin section POST did not answer the sent print request
$(head -c 400 <<<"$print_sent")"
grep -q '<html' <<<"$print_sent" && fail "a section POST answered the whole page"
print_invalid="$(curl -sk -H 'Sec-Fetch-Site: same-origin' --data-urlencode 'name=' --data-urlencode 'email=nope' "$url/projects/corridors/?foehn_sections=print-request")"
grep -q 'print-request__error' <<<"$print_invalid" || fail "a section POST with invalid fields did not answer the form with its errors"
print_cross="$(curl -sk -o /dev/null -w '%{http_code}' -H 'Origin: https://other.example' -H 'Sec-Fetch-Site: cross-site' --data-urlencode 'name=Ada' --data-urlencode 'email=ada@example.com' "$url/projects/corridors/?foehn_sections=print-request")"
[ "$print_cross" = "403" ] || fail "a cross-origin section POST answered HTTP $print_cross, not 403"
printf '✓ %s\n' "the print request form posts to its own section, from the same origin only"

search="$(curl -sk "$url/?s=series&post_type=project")"
grep -q '<input type="hidden" name="post_type" value="project">' <<<"$search" ||
	fail "a new search from the results page drops the post_type the URL holds"
grep -q 'href="/?s=series&#038;post_type=post"' <<<"$search" || fail "the search page does not offer the other post types with query_url()"
printf '✓ %s\n' "the search page keeps and changes its arguments with the query helpers"

# Image transforms, end to end. The plate crops to two ratios, which is where
# #[AsImageSize] stops being the answer: a registered size is one shape, and one
# registered today applies to nothing already uploaded. So photograph.twig asks
# for the crop and GlideTransformer produces it.
#
# `sed` because the URL arrives HTML-escaped, and `&amp;` in a request is four
# parameters named wrongly rather than one named `fm`.
transform="$(curl -sk "$url/projects/corridors/" | grep -oE 'https?://[^" ]+/_image/[^" ]+' | head -n1 | sed 's/&amp;/\&/g')"

[ -n "$transform" ] || fail "the project page emitted no image transforms

Either no ImageTransformer is configured — in which case image_url() correctly
returned the source URL and this assertion is the only thing that noticed — or
league/glide is missing. See theme/app/foehn.config.php.

$(curl -sk "$url/projects/corridors/" | grep -oE '<img[^>]*src=\"[^\"]*\"' | head -3)"

base="${transform%%\?*}"

case "$transform" in
*"s="*) fail "a transform URL carries a signature, which nothing produces any more:

    $transform" ;;
esac

served="$(curl -sk -o /dev/null -w '%{http_code} %{content_type}' "$transform")"

case "$served" in
"200 image/webp") ;;
*) fail "a transform was not produced

    url:      $transform
    response: $served

The route runs on a cache miss and reads the original out of the bucket. A 404
here is usually GlideConfig reaching a different bucket than the uploads went
to — its client comes from the s3-uploads plugin so that cannot drift, but a
site without the plugin builds one from the S3_UPLOADS_* constants alone.

$(curl -sk "$transform" | head -c 300)" ;;
esac

printf '✓ an image transform is produced and served\n'

# The hero of the About page is the Figure of studiometa/ui with the src, srcset and
# sizes of image_sources(): eager, so the browser selects a file before any script
# runs. The src and the smallest candidate of the srcset must be served.
about="$(curl -sk "$url/about/")"
hero_img="$(grep -oE '<img[^>]*class="figure__img[^>]*' <<<"$about" | head -n1)"
hero="$(grep -oE ' src="[^"]+/_image/[^"]+"' <<<"$hero_img" | sed -e 's/^ src="//' -e 's/"$//' -e 's/&amp;/\&/g')"
[ -n "$hero" ] || fail "the About hero has no Glide URL"
grep -qE 'srcset="[^"]*/_image/[^" ]+ 800w' <<<"$hero_img" || fail "the About hero has no srcset of Glide URLs"
grep -q 'sizes="100vw"' <<<"$hero_img" || fail "the About hero has no sizes"
hero_small="$(grep -oE 'srcset="[^" ]+' <<<"$hero_img" | sed -e 's/^srcset="//' -e 's/&amp;/\&/g')"
for hero_url in "$hero" "$hero_small"; do
	served="$(curl -sk -o /dev/null -w '%{http_code} %{content_type}' "$hero_url")"
	[ "$served" = "200 image/webp" ] || fail "a hero transform was not served

    url:      $hero_url
    response: $served"
done
printf '✓ %s\n' "the About hero has a srcset of transforms that are served"

# The first plate of a project is eager, as the About hero: the srcset of image_sources(),
# cropped to the plate, and no FigureGlide. Its smallest candidate must be served.
first_plate="$(curl -sk "$url/projects/corridors/" | grep -oE '<img[^>]*class="figure__img[^>]*' | head -n1)"
grep -q 'fetchpriority="high"' <<<"$first_plate" || fail "the first plate of a project is not eager
$first_plate"
plate_small="$(grep -oE 'srcset="[^" ]+' <<<"$first_plate" | sed -e 's/^srcset="//' -e 's/&amp;/\&/g')"
grep -q 'fit=crop' <<<"$plate_small" || fail "the srcset of the first plate is not cropped: $plate_small"
served="$(curl -sk -o /dev/null -w '%{http_code} %{content_type}' "$plate_small")"
[ "$served" = "200 image/webp" ] || fail "the first candidate of the first plate was not served

    url:      $plate_small
    response: $served"
printf '✓ %s\n' "the first plate of a project has a srcset of cropped transforms that are served"

# Every other image is the Figure of studiometa/ui with FigureGlide: the browser sets
# `w` and `h` of the template URL to the rendered size, on the grid of GlideConfig.
# Each page must mount it with the grid of the route, and a size on that grid, as the
# component asks for it, must be served: the cards of the homepage, the plates of a
# project, the contact sheet of a journal entry.
for page in "/" "/projects/corridors/" "/notes-on-corridors/"; do
	html="$(curl -sk "$url$page")"
	figure="$(grep -oE '<figure[^>]*data-component="FigureGlide"[^>]*>' <<<"$html" | head -n1)"
	[ -n "$figure" ] || fail "$page has no image that mounts FigureGlide"
	grep -q 'data-option-step="100"' <<<"$figure" && grep -q 'data-option-max-size="2600"' <<<"$figure" ||
		fail "FigureGlide on $page does not have the grid of GlideConfig
$figure"
	glide="$(grep -A3 -F "$figure" <<<"$html" | grep -oE 'data-src="[^"]+/_image/[^"?]+' | head -n1 | sed 's/^data-src="//')"
	[ -n "$glide" ] || fail "the first FigureGlide image of $page has no Glide URL"
	served="$(curl -sk -o /dev/null -w '%{http_code} %{content_type}' "$glide?w=700&h=500&fit=crop&fm=webp")"
	[ "$served" = "200 image/webp" ] || fail "a size on the grid of FigureGlide was not served

    url:      $glide?w=700&h=500&fit=crop&fm=webp
    response: $served"
done
printf '✓ %s\n' "the cards, the plates and the contact sheet mount FigureGlide on the grid, and its sizes are served"

# The point of caching a transform is that the second request never reaches PHP:
# booting WordPress costs more than the transform saves. That only works because
# the cache path spells the transform out — nginx assembles it from named
# arguments. Glide's own xxh3 key is one nginx cannot compute, and a rule pointed
# at that would miss every time while the pages looked perfectly correct.
#
# The status is the one of the nginx cache, at the end of the access log line
# (.ddev/nginx_full/00-foehn-image-cache.conf), not in a response header.
image_cache_status() {
	curl -sk -o /dev/null "$1"
	local path="/${1#*://*/}"
	ddev exec "grep -F '\"GET $path HTTP' /var/log/nginx/access.log | tail -n1" 2>/dev/null |
		tr -d '\r' | sed -n 's/.* cache=\([A-Z]*\)$/\1/p'
}

# The object is in the bucket now, so this request fills the nginx cache.
image_cache_status "$transform" >/dev/null
cached="$(image_cache_status "$transform")"

[ "$cached" = "HIT" ] || fail "the second request for a transform was not a hit of the nginx cache (cache=$cached)

    url: $transform

.ddev/nginx/image-cache.conf maps /_image/<path>?w=&h=&fit=&fm= onto the cached
object at cache/glide/<path>/<w>x<h>-<fit>-<fm>. An empty status means PHP
answered: either the rule is not loaded or the object is not where the rule looks.

$(ddev exec 'tail -n 5 /var/log/nginx/access.log' 2>/dev/null)"

printf '✓ a cached transform is served from the nginx cache, without booting WordPress\n'

assert_nosniff "$transform" "a transform from the nginx cache"
# A size that no page asks for: PHP builds it on the first run of this test.
assert_nosniff "$base?w=1100&h=700&fit=crop&fm=avif" "a transform that PHP builds"
printf '✓ %s\n' "a transform sends nosniff once, from the cache and from PHP"

# The key of the nginx cache is the object path, not the request URI: the same
# transform with its arguments in another order, or with one more argument, is the
# same entry. With `$request_uri` as the key, each one would go to the bucket.
reordered="$base?$(tr '&' '\n' <<<"${transform#*\?}" | sort -r | paste -sd'&' -)"
[ "$reordered" != "$transform" ] || fail "the reordered URL is the same as the transform: $transform"

for variant in "$reordered" "$transform&smoke=$RANDOM"; do
	cached="$(image_cache_status "$variant")"
	[ "$cached" = "HIT" ] || fail "another spelling of a cached transform was not a hit of the nginx cache (cache=$cached)

    url: $variant

The cache key must be \$uri after the rewrite, not \$request_uri."
done

printf '✓ another order of the arguments, or one more argument, hits the same cache entry\n'

# Nothing is signed, so what stands between the site and `?w=9999` is that the
# route refuses to build it. Each of these is a different way of asking for a
# transform outside the bounds, and each must be turned down rather than served.
for bad in "w=9999" "w=600&fit=stretch" "w=600&fm=gif" "fit=crop"; do
	refused="$(curl -sk -o /dev/null -w '%{http_code}' "$base?$bad")"

	[ "$refused" = "400" ] || fail "an out-of-bounds transform was answered with HTTP $refused, not 400

    url: $base?$bad

GlideConfig::normalise() bounds sizes to a grid and fit/fm to a short list. If
this is a 200, the cache an image can have is no longer finite."
done

printf '✓ a transform outside the bounds is refused\n'

# PHP answers this one: nginx sends nosniff and hides the copy of GlideRoute.
assert_nosniff "$base?w=9999" "a transform that GlideRoute refuses"
printf '✓ %s\n' "a refused transform sends nosniff once"

# The one that matters most, and the least obvious. Glide's getAllParams() ends
# with array_merge($all, $params), so any parameter that survives to it overrides
# what the server configured — an unknown key is not ignored, it wins. Smuggling
# `q=5` past the route would mean the cache key says one thing and the bytes are
# another; `blur=90` would mean arbitrary CPU on demand.
#
# Byte-for-byte identical to the clean request is the proof: same file, so the
# extra parameters reached nothing.
clean_bytes="$(curl -sk -o /dev/null -w '%{size_download}' "$transform")"
smuggled_bytes="$(curl -sk -o /dev/null -w '%{size_download}' "$transform&q=5&blur=90&p=x")"

[ "$clean_bytes" = "$smuggled_bytes" ] && [ "$clean_bytes" != "0" ] || fail "a smuggled parameter changed the image

    clean:    $clean_bytes bytes — $transform
    smuggled: $smuggled_bytes bytes — with &q=5&blur=90 appended

Only GlideConfig::PARAMS may reach Glide. Anything else overrides the server."

printf '✓ a parameter outside the allowlist reaches nothing\n'

# studiometa/ui, both halves. The markup can only exist if the @ui Twig namespace
# resolved, which only happens when StudiometaUi is opted in and the package is
# installed — the framework's own unit test for that path is skipped, because there
# the package is a `suggest` and absent.
check_page "/about/" 'data-component="DisclosureGroup"' "an @ui component renders through the Twig namespace"

# #[AsJsonLd] and JsonLd::add(), read as a visitor gets them: each script must be
# valid JSON, and each node where Føhn prints it. A project page gets the node of
# ProjectJsonLd in <head>. The About page gets the FAQPage that its FAQ block adds while
# it renders, so in the body: Føhn prints it on wp_footer.
project_json_ld="$(curl -sk "$url/projects/corridors/" | php tests/smoke/json-ld.php)" ||
	fail "a project page holds JSON-LD that is not valid JSON"
[ "$project_json_ld" = "head CreativeWorkSeries" ] || fail "a project page does not hold its CreativeWorkSeries in <head>
$project_json_ld"
about_json_ld="$(curl -sk "$url/about/" | php tests/smoke/json-ld.php)" ||
	fail "the about page holds JSON-LD that is not valid JSON"
[ "$about_json_ld" = "body FAQPage" ] || fail "the FAQ block of the about page does not add its FAQPage in the footer
$about_json_ld"
printf '✓ %s\n' "a project page and the FAQ block print valid JSON-LD, each where Føhn puts it"

# The values of the nodes, not only their type: ProjectJsonLd reads them through the
# accessors of Demo\Models\Project, so an accessor that returns nothing leaves the
# type in place and the node empty. One photograph per plate of the page.
corridors_series="$(curl -sk "$url/projects/corridors/" | php tests/smoke/json-ld.php CreativeWorkSeries)" ||
	fail "a project page has no CreativeWorkSeries node"
corridors_plates="$(curl -sk "$url/projects/corridors/" | grep -c 'class="plate ')"
for line in \
	"@id $url/projects/corridors/#series" \
	"url $url/projects/corridors/" \
	"name Corridors" \
	"description Six months spent in the circulation spaces of office buildings, photographing what nobody looks at on the way through." \
	"hasPart $corridors_plates Photograph" \
	"locationCreated Strasbourg, Basel" \
	"sponsor Self-initiated"; do
	grep -qxF "$line" <<<"$corridors_series" || fail "the CreativeWorkSeries of a project page does not hold: $line
$corridors_series"
done
[ "$corridors_plates" -ge 5 ] || fail "the corridors page shows $corridors_plates photographs, expected at least 5"
about_faq="$(curl -sk "$url/about/" | php tests/smoke/json-ld.php FAQPage)" ||
	fail "the about page has no FAQPage node"
grep -qxF "mainEntity 4 Question" <<<"$about_faq" || fail "the FAQPage of the about page does not hold the 4 questions of its block
$about_faq"
printf '✓ %s\n' "the JSON-LD of a project holds its photographs, place, client and URL, and the FAQPage its 4 questions"

# Unsplash asks that photographers be credited. The credit is stored on the
# attachment at import and printed under every plate, so its absence is a licensing
# problem rather than a cosmetic one.
credits="$(curl -sk "$url/projects/corridors/" | grep -c 'class="credit"')"
plates="$(curl -sk "$url/projects/corridors/" | grep -c 'class="plate ')"

[ "$credits" -ge 5 ] && [ "$credits" = "$plates" ] || fail "every photograph must carry a credit
  plates:  $plates
  credits: $credits"

printf '✓ every photograph is credited\n'

# The counts on the homepage are cached under a tag, and saving a project flushes it.
# shellcheck disable=SC2016  # the container expands it, not this shell
cached_stats() {
	ddev exec 'cd /var/www/html && wp eval "echo Studiometa\\Foehn\\Kernel::get(Studiometa\\Foehn\\Contracts\\CacheInterface::class)->has(Demo\\Controllers\\FrontPageController::STATS_KEY) ? \"yes\" : \"no\";"' 2>/dev/null | tr -d '\r' | tail -n1
}

curl -sk -o /dev/null "$url/"
[ "$(cached_stats)" = "yes" ] || fail "the homepage did not cache its counts under the projects tag"
corridors_id="$(ddev exec "cd /var/www/html && wp eval 'echo get_page_by_path(\"corridors\", OBJECT, \"project\")->ID;'" 2>/dev/null | tr -d '\r' | tail -n1)"
ddev exec "cd /var/www/html && wp post update $corridors_id --menu_order=1" >/dev/null 2>&1
[ "$(cached_stats)" = "no" ] || fail "saving a project did not flush the projects cache tag"
printf '✓ %s\n' "a tagged cache entry is flushed when a project is saved"

# public/ is copied into web/ by the installer, and served from the site's root.
check_page "/robots.txt" '^Sitemap: https://' "robots.txt from public/ names the sitemap"
check_page "/.well-known/security.txt" '^Contact: ' "security.txt from public/ is served"
favicon_type="$(curl -sk -o /dev/null -w '%{http_code} %{content_type}' "$url/favicon.ico")"
[ "$favicon_type" = "200 image/x-icon" ] || fail "GET /favicon.ico answered $favicon_type"
# The other checks of the profile fail here on purpose: this is not production.
verify="$(ddev exec 'cd /var/www/html && wp foehn verify --profile=production' 2>/dev/null | tr -d '\r' || true)"
grep -qE '^pass +public-files ' <<<"$verify" || fail "wp foehn verify finds the web root out of step with public/
$(grep -E 'public-files' <<<"$verify")"
printf '✓ %s\n' "the web root holds the files of public/, as verify checks"

# The project's own commands go under `wp app`, the default cliNamespace.
stats="$(ddev exec 'cd /var/www/html && wp app projects:stats' 2>/dev/null | tr -d '\r' || true)"
grep -q '^6 series, [0-9]* photographs\.$' <<<"$stats" || fail "wp app projects:stats did not list the six series
$stats"
printf '✓ %s\n' "a project command runs under wp app"

# A command that writes stops in production unless it is asked for a dry run. The
# environment variable wins over .env, which Dotenv does not let overwrite it.
order_before="$(ddev exec "cd /var/www/html && wp post list --post_type=project --orderby=ID --order=ASC --field=menu_order" 2>/dev/null | tr -d '\r' | tr '\n' ' ')"
refused="$(ddev exec 'cd /var/www/html && WP_ENVIRONMENT_TYPE=production wp app projects:reorder' 2>&1 | tr -d '\r' || true)"
grep -q '`wp app projects:reorder` changes content or files' <<<"$refused" || fail "wp app projects:reorder ran in production without --force or --dry-run
$(tail -5 <<<"$refused")"
dry_run="$(ddev exec 'cd /var/www/html && WP_ENVIRONMENT_TYPE=production wp app projects:reorder --dry-run' 2>&1 | tr -d '\r' || true)"
grep -q 'Nothing was written' <<<"$dry_run" || fail "wp app projects:reorder --dry-run did not run in production
$(tail -5 <<<"$dry_run")"
order_after="$(ddev exec "cd /var/www/html && wp post list --post_type=project --orderby=ID --order=ASC --field=menu_order" 2>/dev/null | tr -d '\r' | tr '\n' ' ')"
[ "$order_before" = "$order_after" ] || fail "a refused run or a dry run of projects:reorder changed the order"
printf '✓ %s\n' "a command that writes stops in production, and runs there with --dry-run"

# Discovery reports every class it skips, and the reason. The demo has none.
problems="$(ddev exec 'cd /var/www/html && wp foehn inspect problems --format=json' 2>/dev/null | tr -d '\r' | tail -n1)"
[ "$problems" = '{"problems":[]}' ] || fail "wp foehn inspect problems is not empty
$problems"
printf '✓ %s\n' "wp foehn inspect problems reports nothing"

# foehn.local.config.php traces every request: the response names its trace, and the
# trace names the controller that rendered the page.
trace_id="$(curl -sk -D- -o /dev/null "$url/about/" | tr -d '\r' | grep -i '^x-foehn-trace:' | cut -d' ' -f2)"
[ -n "$trace_id" ] || fail "GET /about/ has no X-Foehn-Trace header"
trace="$(ddev exec "cd /var/www/html && wp foehn trace $trace_id --format=json" 2>/dev/null | tr -d '\r' | tail -n1)"
grep -q '"controller":"Demo\\\\Controllers\\\\PageController"' <<<"$trace" || fail "wp foehn trace $trace_id does not name PageController
$(head -c 400 <<<"$trace")"
printf '✓ %s\n' "a request trace names the controller that rendered the page"

# PageSeeder writes the About page with two scheduled paragraphs: one shows between
# its two dates, the other only from 2099. Checked on the site restored from
# demo.sql.gz, before the seed below, so a dump without them fails here.
about="$(curl -sk "$url/about/")"
grep -q 'Open studio on the first Saturday' <<<"$about" || fail "the about page does not show the paragraph scheduled for now"
grep -q 'The retrospective opens' <<<"$about" && fail "the about page shows the paragraph scheduled from 2099"
printf '✓ %s\n' "a scheduled block shows only between its dates"

# The editor half: the "Schedule" panel script that composer install copies from
# studiometa/foehn. Without it, BlockSchedule enqueues nothing and says nothing while
# debug is off, so editors cannot set the dates.
schedule_status="$(curl -sk -o /dev/null -w '%{http_code}' "$url/wp-content/foehn/schedule.js")"
[ "$schedule_status" = "200" ] || fail "GET /wp-content/foehn/schedule.js answered HTTP $schedule_status"
printf '✓ %s\n' "the Schedule panel script is served"

# The seeders in theme/app/Seeders write the whole portfolio, and they must be
# idempotent: on a site that already holds it, they find every post by slug and
# every photograph by its Unsplash id, and write no copy. The site here came from
# the dump, which is a seeded site, so no count may move.
content_counts() {
	# shellcheck disable=SC2016  # the container expands $type, not this shell
	ddev exec 'cd /var/www/html && for type in project testimonial page post nav_menu_item; do wp post list --post_type=$type --post_status=any --format=count; done; wp post list --post_type=attachment --post_status=inherit --meta_key=unsplash_id --format=count' 2>/dev/null |
		tr -d '\r' | grep -xE '[0-9]+' | tr '\n' ' '
}

before="$(content_counts)"
seed_output="$(ddev exec 'cd /var/www/html && wp foehn seed' 2>&1)" ||
	fail "wp foehn seed failed
$(printf '%s\n' "$seed_output" | grep -v Deprecated | tail -12)"
after="$(content_counts)"

[ -n "$before" ] && [ "$before" = "$after" ] || fail "a second seed changed the amount of content
  before: $before (projects, testimonials, pages, posts, menu items, photographs)
  after:  $after"

printf '✓ wp foehn seed runs again and duplicates nothing\n'

# Demo\Blocks\FieldNote declares a block style and a block variation of the core
# group block, and JournalSeeder writes a field note. Checked after the seed above,
# which writes the note on a site restored from an older dump.
check_page "/notes-on-corridors/" '<aside class="[^"]*is-style-field-note' "a journal post holds a group with the field note block style"
check_page "/notes-on-corridors/" 'is-style-field-note { border-left' "the inline style of the field note block style is printed"

# The release step of the deploy runs the migrations of theme/app/Migrations. A
# second run finds nothing to do, and migrate:status then lists none as pending.
migrate_output="$(ddev exec 'cd /var/www/html && wp foehn migrate && wp foehn migrate' 2>&1)" ||
	fail "wp foehn migrate failed
$(printf '%s\n' "$migrate_output" | grep -v Deprecated | tail -12)"
grep -q 'Nothing to migrate' <<<"$migrate_output" || fail "a second wp foehn migrate did not find every migration run
$(printf '%s\n' "$migrate_output" | grep -v Deprecated | tail -12)"
migrate_status="$(ddev exec 'cd /var/www/html && wp foehn migrate:status' 2>/dev/null | tr -d '\r' || true)"
if ! grep -qE '^run +[^ ]+ +2026-12-01_add_french_translation ' <<<"$migrate_status" ||
	! grep -qE ', 0 pending,' <<<"$migrate_status"; then
	fail "wp foehn migrate:status lists a pending migration after wp foehn migrate
$migrate_status"
fi
printf '✓ wp foehn migrate runs the demo migrations once, and none is pending\n'

# #[AsAbility] on Demo\Abilities\FindProjects: the REST API of the Abilities API
# lists the ability with the input schema that Føhn made from FindProjectsInput, and
# runs it. The output is a list of ProjectSummary DTOs, turned into arrays.
abilities="$(ddev exec 'cd /var/www/html && wp eval-file tests/smoke/abilities.php' 2>&1 | tr -d '\r' || true)"
if ! grep -qx 'listed public year,limit' <<<"$abilities" || ! grep -qE '^ran 1 .+' <<<"$abilities"; then
	fail "the REST API does not list or run the demo/find-projects ability
$(grep -v Deprecated <<<"$abilities" | tail -12)"
fi
printf '✓ the REST API lists the demo/find-projects ability and runs it\n'
