# syntax=docker/dockerfile:1

# PHPBench micro benchmarks: the starter and the demo, installed for production
# on top of the runtime image of docker/wordpress/ (target `db`), and PHPBench.
#
# Build context: the repository root. run.sh builds the runtime image first and
# passes its tag in RUNTIME_IMAGE.

ARG RUNTIME_IMAGE=foehn-phpbench-runtime:local

###############################################################################
# The Føhn packages of this repository, as path repositories (as CI does).
###############################################################################
FROM ${RUNTIME_IMAGE} AS packages

WORKDIR /src

COPY packages/foehn/ packages/foehn/
COPY packages/acf/ packages/acf/
COPY packages/places/ packages/places/
COPY packages/search/ packages/search/
COPY packages/base/ packages/base/
COPY packages/base-dev/ packages/base-dev/
COPY packages/installer/ packages/installer/
COPY packages/scaffold/ packages/scaffold/
COPY benchmarks/phpbench/docker/path-repositories.sh /usr/local/bin/path-repositories

###############################################################################
# The starter, as the HTTP benchmark installs it.
###############################################################################
FROM packages AS starter

COPY packages/starter/ packages/starter/
COPY benchmarks/phpbench/locks/ /tmp/locks/

WORKDIR /src/packages/starter

RUN set -eu; \
    path-repositories foehn:foehn foehn-base:base foehn-base-dev:base-dev foehn-installer:installer foehn-scaffold:scaffold; \
    if [ -f /tmp/locks/starter.lock ]; then cp /tmp/locks/starter.lock composer.lock; fi; \
    composer install --no-dev --optimize-autoloader --no-interaction --no-progress; \
    test -f web/wp-config.php; \
    rm -f .env

###############################################################################
# The demo: each feature, with the add-ons acf, places and search.
###############################################################################
FROM packages AS demo

COPY packages/demo/ packages/demo/
COPY benchmarks/phpbench/locks/ /tmp/locks/

WORKDIR /src/packages/demo

RUN set -eu; \
    path-repositories foehn:foehn foehn-acf:acf foehn-places:places foehn-search:search foehn-installer:installer; \
    if [ -f /tmp/locks/demo.lock ]; then cp /tmp/locks/demo.lock composer.lock; fi; \
    composer install --no-dev --optimize-autoloader --no-interaction --no-progress; \
    rm -f .env

###############################################################################
# PHPBench, in its own project. Its autoloader is never loaded next to a theme's.
###############################################################################
FROM ${RUNTIME_IMAGE} AS tool

WORKDIR /bench/tool

COPY benchmarks/phpbench/composer.json benchmarks/phpbench/composer.lock ./

RUN composer install --no-dev --optimize-autoloader --no-interaction --no-progress

###############################################################################
# The benchmark image.
###############################################################################
FROM ${RUNTIME_IMAGE}

# OPcache on for the CLI, with the production settings of the HTTP benchmark.
COPY benchmarks/php/zz-bench-opcache.ini /usr/local/etc/php/conf.d/zz-bench-opcache.ini
COPY benchmarks/phpbench/docker/zz-phpbench.ini /usr/local/etc/php/conf.d/zz-phpbench.ini

COPY --from=starter /src/packages/starter/ /bench/starter/
COPY --from=demo /src/packages/demo/ /bench/demo/
COPY --from=tool /bench/tool/ /bench/tool/
COPY benchmarks/wp/seed.php /bench/seed.php

RUN mkdir -p /bench/starter/web/wp-content/cache /bench/starter/web/wp-content/uploads
