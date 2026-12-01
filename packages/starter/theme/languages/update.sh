#!/usr/bin/env bash
#
# The strings of the theme in starter-theme.pot, and their French translation in fr_FR.mo.
#
#     ddev exec theme/languages/update.sh
#
# WP-CLI reads the strings of the PHP classes, and not the Twig templates. xgettext
# reads those: the expressions of a template, `{{ … }}` and `{% … %}`, are close
# enough to Python for its Python parser, and the HTML around them is not, so only
# the expressions with the `'starter-theme'` text domain go to it. Then each
# `<locale>.po` file gets the new strings and is compiled.
#
# msgmerge adds a new string with an empty translation, or a guess marked `fuzzy`.
# Translate them in the `.po` file and run this again. To add a language, copy
# starter-theme.pot to `<locale>.po`, set its `Language` and `Plural-Forms` headers,
# translate it and run this again.

set -euo pipefail

cd "$(dirname "$0")"

work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT

wp i18n make-pot .. "$work/php.pot" \
	--domain=starter-theme \
	--exclude=dist,assets,templates,languages \
	--skip-js --skip-block-json --skip-theme-json

while IFS= read -r template; do
	mkdir -p "$work/$(dirname "$template")"
	perl -0777 -ne 's/\{#.*?#\}//sg; while (/(\{\{.*?\}\}|\{%.*?%\})/sg) { my $e = $1; print "$e\n" if $e =~ /'"'"'starter-theme'"'"'/ }' "../$template" >"$work/$template"
done < <(cd .. && find templates -name '*.twig' | sort)

(
	cd "$work"
	find templates -name '*.twig' | sort | xargs xgettext \
		--language=Python --from-code=UTF-8 --no-wrap --add-location=file --force-po \
		--keyword= --keyword=__:1 --keyword=_x:1,2c --keyword=_n:1,2 \
		-o twig.pot
)

msgcat --use-first --no-wrap "$work/php.pot" "$work/twig.pot" -o starter-theme.pot

for po in *.po; do
	msgmerge --quiet --update --backup=none --no-wrap "$po" starter-theme.pot
	# A string the theme no longer has goes, rather than staying commented out.
	msgattrib --no-obsolete --no-wrap -o "$po" "$po"
	msgfmt --check -o "${po%.po}.mo" "$po"
done
