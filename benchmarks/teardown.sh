#!/usr/bin/env bash
# Stop the benchmark site and remove its container, database volume and images.
# Touches only the `foehn-bench` Compose project and the two images it built.
#
#   benchmarks/teardown.sh
set -euo pipefail

cd "$(dirname "$0")"

export BENCH_PROJECT="${BENCH_PROJECT:-foehn-bench}" BENCH_PORT="${BENCH_PORT:-8081}"
export COMPOSE_PROJECT_NAME="$BENCH_PROJECT"

docker compose -f compose.yml down --volumes --remove-orphans
docker image rm -f "$BENCH_PROJECT-site:local" "${RUNTIME_IMAGE:-foehn-bench-runtime:local}" > /dev/null 2>&1 || true

echo "Removed the foehn-bench site."
