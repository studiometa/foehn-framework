#!/usr/bin/env bash
# Stop the benchmark site and remove its container, database volume and images.
# Touches only the `foehn-bench` Compose project and the two images it built.
#
#   benchmarks/teardown.sh
set -euo pipefail

cd "$(dirname "$0")"

export COMPOSE_PROJECT_NAME=foehn-bench

docker compose -f compose.yml down --volumes --remove-orphans
docker image rm -f foehn-bench-site:local "${RUNTIME_IMAGE:-foehn-bench-runtime:local}" > /dev/null 2>&1 || true

echo "Removed the foehn-bench site."
