#!/usr/bin/env bash
# Compare the HTML of two scenarios, URL by URL.
#
#   benchmarks/compare-markup.sh foehn timber
#
# Switches the site to each scenario with scenario.sh, fetches each path of
# urls.txt, removes what changes from one request to the next, and prints the byte
# sizes and a unified diff per URL. Exit status 0 when every page is the same, 1
# when one differs. The site is left on the second scenario.
#
# Normalized before the diff: nonces, `ver=` query strings, the Føhn page cache
# comment and HTML comments with a time in them. The byte sizes are given before
# and after.
#
# BENCH_COMPARE_WHITESPACE=collapse also collapses each run of white space, and the
# white space between tags and before `>`: for templates in different languages
# (plain PHP against Twig), where only the indentation differs.
#
# BENCH_COMPARE_SKIP_SWITCH=1 fetches without switching: set the scenario by hand
# before each half (useful against a remote site with BENCH_URL).
set -euo pipefail

cd "$(dirname "$0")"

if [ $# -ne 2 ]; then
    echo "Usage: $0 <scenarioA> <scenarioB>" >&2
    exit 64
fi

export BENCH_PROJECT="${BENCH_PROJECT:-foehn-bench}" BENCH_PORT="${BENCH_PORT:-8081}"
base_url="${BENCH_URL:-http://127.0.0.1:$BENCH_PORT}"
mapfile -t paths < <(grep -v '^\s*$' urls.txt)

work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT

normalize() {
    sed -E \
        -e 's/(nonce["'"'"']?[:=] *["'"'"']?)[0-9a-f]{10}/\1NONCE/gi' \
        -e 's/(_wpnonce=)[0-9a-f]{10}/\1NONCE/g' \
        -e 's/([?&](#038;)?)ver=[^"'"'"'&]*/\1ver=VER/g' \
        -e 's/<!-- foehn cache: [^>]*-->//g' \
        -e 's/<!--[^>]*[0-9]{2}:[0-9]{2}:[0-9]{2}[^>]*-->//g' |
        if [ "${BENCH_COMPARE_WHITESPACE:-}" = collapse ]; then
            tr -s ' \t\n' ' ' | sed -E -e 's/ >/>/g' -e 's/> </></g' -e 's/></>\n</g'
        else
            cat
        fi
}

fetch() {
    local scenario="$1" index=0
    if [ "${BENCH_COMPARE_SKIP_SWITCH:-0}" != 1 ]; then
        ./scenario.sh "$scenario" | grep -E '^==> (Scenario|Ready)|X-Bench-Probe' >&2
    fi
    for path in "${paths[@]}"; do
        curl -fsS "$base_url$path" > "$work/$scenario.$index.raw"
        normalize < "$work/$scenario.$index.raw" > "$work/$scenario.$index.html"
        index=$((index + 1))
    done
}

a="$1"
b="$2"
fetch "$a"
fetch "$b"

status=0
index=0
for path in "${paths[@]}"; do
    raw_a="$(wc -c < "$work/$a.$index.raw")"
    raw_b="$(wc -c < "$work/$b.$index.raw")"
    norm_a="$(wc -c < "$work/$a.$index.html")"
    norm_b="$(wc -c < "$work/$b.$index.html")"
    printf '==> %s  %s=%s bytes (%s normalized)  %s=%s bytes (%s normalized)\n' \
        "$path" "$a" "$raw_a" "$norm_a" "$b" "$raw_b" "$norm_b"
    if diff -u --label "$a$path" --label "$b$path" "$work/$a.$index.html" "$work/$b.$index.html"; then
        echo "    same HTML"
    else
        status=1
    fi
    index=$((index + 1))
done

exit "$status"
