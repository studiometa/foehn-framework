#!/usr/bin/env bash
# Translates one sentence with a binary and the en-fr model of engine.lock.json.
#
#   smoke-test.sh <binary> <engine.lock.json>
set -euo pipefail

binary=$(realpath "$1")
lock=$2
pair=en-fr
dir=$(mktemp -d)
trap 'rm -rf "$dir"' EXIT

lines=()
while IFS=$'\t' read -r role name location sha256; do
  curl -sfL "https://firefox-settings-attachments.cdn.mozilla.net/$location" -o "$dir/$name"
  echo "$sha256  $dir/$name" | sha256sum -c --quiet -
  lines+=("$role $dir/$name")
done < <(jq -r --arg pair "$pair" '.models.pairs[$pair].files[] | [.role, .name, .location, .sha256] | @tsv' "$lock")

file_of() { for line in "${lines[@]}"; do [ "${line%% *}" = "$1" ] && echo "${line#* }"; done; }

cat > "$dir/config.yml" <<YAML
models:
  - $(file_of model)
vocabs:
  - $(file_of vocab)
  - $(file_of vocab)
shortlist:
  - $(file_of lex)
  - false
beam-size: 1
normalize: 1.0
word-penalty: 0
max-length-break: 128
mini-batch-words: 1024
workspace: 128
max-length-factor: 2.0
skip-cost: true
cpu-threads: 0
quiet: true
quiet-translation: true
gemm-precision: int8shiftAlphaAll
alignment: soft
YAML

output=$(printf 'TThe knife is sharp.\0H<p>Contact <strong>our team</strong>.</p>\0' | "$binary" --model-config-paths "$dir/config.yml" | tr '\0' '\n')
echo "$output"

[ "$(printf '%s\n' "$output" | sed '/^$/d' | wc -l)" -eq 2 ]
grep -q '<strong>' <<<"$output"
! grep -q 'The knife is sharp' <<<"$output"
