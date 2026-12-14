#!/usr/bin/env bash
# Run the PHPBench micro benchmarks in Docker, and write the results to
# benchmarks/results/phpbench/.
#
#   benchmarks/phpbench/run.sh                         # every benchmark
#   benchmarks/phpbench/run.sh --filter=TwigBench      # arguments go to `phpbench run`
#   PHPBENCH_CPUS=4-7 benchmarks/phpbench/run.sh       # pin to other CPUs (default 0-3)
#
# The first run builds the images (some minutes) and writes locks/starter.lock and
# locks/demo.lock, so that the next builds install the same versions.
set -euo pipefail

cd "$(dirname "$0")"
here="$(pwd)"
root="$(cd ../.. && pwd)"

cpus="${PHPBENCH_CPUS:-0-3}"
runtime="${PHPBENCH_RUNTIME_IMAGE:-foehn-phpbench-runtime:local}"
image="${PHPBENCH_IMAGE:-foehn-phpbench:local}"
results="$root/benchmarks/results/phpbench"

echo "==> Building the runtime image ($runtime, target db)"
docker build --target db -t "$runtime" "$root/docker/wordpress"

echo "==> Building the benchmark image ($image)"
docker build -f "$here/Dockerfile" --build-arg "RUNTIME_IMAGE=$runtime" -t "$image" "$root"

# The starter and the demo keep no composer.lock. The first build resolves the
# versions, and this copies the locks out for the next builds.
for project in starter demo; do
    if [ ! -f "locks/$project.lock" ]; then
        echo "==> Writing benchmarks/phpbench/locks/$project.lock"
        docker run --rm --entrypoint cat "$image" "/bench/$project/composer.lock" > "locks/$project.lock"
    fi
done

mkdir -p "$results"

echo "==> Running on CPUs $cpus"
# No published port, no volume but the sources (read only) and the results. The
# database lives in the container and goes with it. Fixed keys: a local benchmark.
docker run --rm \
    --name "foehn-phpbench-$$" \
    --cpuset-cpus "$cpus" \
    --memory 2g --memory-swap 2g \
    -e WP_ENVIRONMENT_TYPE=production \
    -e WP_DEBUG=false \
    -e DISABLE_WP_CRON=true \
    -e DB_USER=wordpress \
    -e DB_PASSWORD=benchmark \
    -e DB_HOST=localhost \
    -e AUTH_KEY=benchmark-auth-key-0000000000000000000000000000000000000000 \
    -e SECURE_AUTH_KEY=benchmark-secure-auth-key-000000000000000000000000000000000 \
    -e LOGGED_IN_KEY=benchmark-logged-in-key-00000000000000000000000000000000000 \
    -e NONCE_KEY=benchmark-nonce-key-000000000000000000000000000000000000000 \
    -e AUTH_SALT=benchmark-auth-salt-000000000000000000000000000000000000000 \
    -e SECURE_AUTH_SALT=benchmark-secure-auth-salt-00000000000000000000000000000000 \
    -e LOGGED_IN_SALT=benchmark-logged-in-salt-0000000000000000000000000000000000 \
    -e NONCE_SALT=benchmark-nonce-salt-00000000000000000000000000000000000000 \
    -e PHPBENCH_CPUS="$cpus" \
    -e HOST_UID="$(id -u)" \
    -e HOST_GID="$(id -g)" \
    -v "$here:/bench/src:ro" \
    -v "$results:/results" \
    --entrypoint /bench/src/docker/container.sh \
    "$image" "$@"

echo "==> Results in benchmarks/results/phpbench/ (phpbench.xml, results.json, results.md)"
