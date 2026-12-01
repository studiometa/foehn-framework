#!/usr/bin/env bash
#
# The strings of the theme in demo-theme.pot, and their French translation in fr_FR.mo.
#
#     ddev exec theme/languages/update.sh
#
# WP-CLI reads the strings of the PHP classes, and not the Twig templates. xgettext
# reads those: the expressions of a template, `{{ … }}` and `{% … %}`, are close
# enough to Python for its Python parser, and the HTML around them is not, so only
# the expressions go to it. An expression with a string of a Føhn package, such as
# `'foehn-places'` in a template override, is left out: the package translates it.
# Then fr_FR.po gets the new strings and is compiled.
#
# msgmerge adds a new string with an empty translation, or a guess marked `fuzzy`.
# Translate them in fr_FR.po and run this again.

set -euo pipefail

cd "$(dirname "$0")"

work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT

wp i18n make-pot .. "$work/php.pot" \
	--domain=demo-theme \
	--exclude=dist,assets,templates,languages \
	--skip-js --skip-block-json --skip-theme-json \
	--headers='{"Report-Msgid-Bugs-To":"https://github.com/studiometa/foehn-framework/issues"}'

while IFS= read -r template; do
	mkdir -p "$work/$(dirname "$template")"
	perl -0777 -ne 's/\{#.*?#\}//sg; while (/(\{\{.*?\}\}|\{%.*?%\})/sg) { print "$1\n" unless $1 =~ /'"'"'foehn-[a-z-]+'"'"'/ }' "../$template" >"$work/$template"
done < <(cd .. && find templates -name '*.twig' | sort)

(
	cd "$work"
	find templates -name '*.twig' | sort | xargs xgettext \
		--language=Python --from-code=UTF-8 --no-wrap --add-location=file \
		--keyword= --keyword=__:1 --keyword=_x:1,2c --keyword=_n:1,2 --keyword=plural:1,2 \
		-o twig.pot
)

msgcat --use-first --no-wrap "$work/php.pot" "$work/twig.pot" -o demo-theme.pot
msgmerge --quiet --update --backup=none --no-wrap fr_FR.po demo-theme.pot
# A string the theme no longer has goes, rather than staying commented out.
msgattrib --no-obsolete --no-wrap -o fr_FR.po fr_FR.po
msgfmt --check -o fr_FR.mo fr_FR.po
