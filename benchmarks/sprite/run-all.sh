#!/usr/bin/env bash
# Runs every scenario on the benchmark machine, ROUNDS times, one after the other.
# The site uses CPUs 0-3 (compose.yml), oha uses OHA_CPUS (default 8-15 here).
# After each round, report.mjs writes results/round-N.md from the latest run of each label.
set -euo pipefail
cd "$(dirname "$0")/.."
export OHA_CPUS="${OHA_CPUS:-8-15}"
ROUNDS="${ROUNDS:-2}"
SCENARIOS="${SCENARIOS:-wp-default php-baseline timber sage foehn foehn-page-cache foehn-page-cache-php wpsc-php}"
RENDERED="wp-default php-baseline timber sage foehn"
for round in $(seq 1 "$ROUNDS"); do
    for s in $SCENARIOS; do
        echo "=== round $round: $s ($(date -u +%H:%M:%S))"
        bash scenario.sh "$s"
        bash run.sh "$s"
        if [[ " $RENDERED " == *" $s "* ]]; then bash metrics.sh "$s"; fi
    done
    node report.mjs > "results/round-$round.md"
    echo "=== round $round done"
done
echo "=== ALL DONE"
