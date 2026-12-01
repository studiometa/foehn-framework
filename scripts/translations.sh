#!/usr/bin/env bash
#
# The strings of the Føhn packages that a site shows, in `<package>/languages/<domain>.pot`,
# and their translations in `<domain>-<locale>.po` and `<domain>-<locale>.mo`.
#
#     scripts/translations.sh
#
# Docker runs it in the `wordpress:cli` image, with gettext: the host needs neither
# WP-CLI nor gettext.
#
# WP-CLI reads the strings of the PHP classes, and not the Twig templates. xgettext
# reads those: the expressions of a template, `{{ … }}` and `{% … %}`, are close
# enough to Python for its Python parser, and the HTML around them is not, so only
# the expressions go to it. `packages/demo/theme/languages/update.sh` does the same
# for the theme of the demo. Here, only the expressions with the text domain of the
# package go to xgettext.
#
# Then each `.po` file gets the new strings and is compiled. msgmerge adds a new string
# with an empty translation, or a guess marked `fuzzy`. Translate them in the `.po`
# file and run this again.
#
# To add a language, copy `<domain>.pot` to `<domain>-<locale>.po`, set its
# `Language` and `Plural-Forms` headers, translate it and run this again.

set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"

if [ "${1:-}" != '--in-container' ]; then
	exec docker run --rm --user root -v "$root:/app" -w /app wordpress:cli sh -c \
		'apk add --no-cache bash gettext perl >/dev/null && bash scripts/translations.sh --in-container && chown -R "$0" packages/*/languages' \
		"$(id -u):$(id -g)"
fi

shopt -s nullglob

# update <package directory> <text domain>
update() {
	local package="$1" domain="$2" work pot po
	work="$(mktemp -d)"
	pot="$package/languages/$domain.pot"
	mkdir -p "$package/languages"

	wp i18n make-pot "$package" "$work/php.pot" \
		--domain="$domain" \
		--exclude=assets,dist,languages,node_modules,resources,skills,stubs,templates,tests,vendor \
		--skip-js --skip-block-json --skip-theme-json \
		--headers='{"Report-Msgid-Bugs-To":"https://github.com/studiometa/foehn-framework/issues"}' \
		--allow-root --quiet

	local pots=("$work/php.pot")

	if [ -d "$package/templates" ]; then
		while IFS= read -r template; do
			mkdir -p "$work/$(dirname "$template")"
			DOMAIN="$domain" perl -0777 -ne 's/\{#.*?#\}//sg; while (/(\{\{.*?\}\}|\{%.*?%\})/sg) { my $e = $1; print "$e\n" if $e =~ /'"'"'\Q$ENV{DOMAIN}\E'"'"'/ }' \
				"$package/$template" >"$work/$template"
		done < <(cd "$package" && find templates -name '*.twig' | sort)

		(
			cd "$work"
			find templates -name '*.twig' | sort | xargs xgettext \
				--language=Python --from-code=UTF-8 --no-wrap --add-location=file --force-po \
				--keyword= --keyword=__:1 --keyword=_x:1,2c --keyword=_n:1,2 \
				-o twig.pot
		)

		pots+=("$work/twig.pot")
	fi

	msgcat --use-first --no-wrap "${pots[@]}" -o "$pot"

	for po in "$package/languages/$domain"-*.po; do
		msgmerge --quiet --update --backup=none --no-wrap "$po" "$pot"
		# A string the package no longer has goes, rather than staying commented out.
		msgattrib --no-obsolete --no-wrap -o "$po" "$po"
		msgfmt --check -o "${po%.po}.mo" "$po"
	done

	rm -rf "$work"
	printf '%s: %s\n' "$domain" "$pot"
}

update packages/foehn foehn
update packages/places foehn-places
