# syntax=docker/dockerfile:1

# The benchmark site: the starter theme of this repository, installed for
# production on top of the runtime image of docker/wordpress/ (target `db`).
#
# Build context: the repository root (see compose.yml). setup.sh builds the
# runtime image first and passes its tag in RUNTIME_IMAGE.

ARG RUNTIME_IMAGE=foehn-bench-runtime:local

###############################################################################
# Front-end assets: the starter's Vite build, with the Vite plugin of this
# repository (a workspace package whose entry point is its own build output).
###############################################################################
FROM node:24-bookworm-slim AS assets

WORKDIR /src

COPY package.json package-lock.json ./
COPY packages/vite-plugin/ packages/vite-plugin/
COPY packages/starter/ packages/starter/
COPY packages/demo/package.json packages/demo/package.json
COPY packages/places/package.json packages/places/package.json

# `--ignore-scripts`: the root `prepare` script installs git hooks, and there is
# no git repository here.
RUN npm ci --ignore-scripts --no-audit --no-fund \
    && npm run build --workspace packages/vite-plugin \
    && npm run build --workspace packages/starter

###############################################################################
# PHP dependencies: the starter's composer.json, with the Føhn packages taken
# from this repository (as CI does), plus the Twenty Twenty-Five theme for the
# `wp-default` scenario.
###############################################################################
FROM ${RUNTIME_IMAGE} AS vendor

WORKDIR /src

COPY packages/foehn/ packages/foehn/
COPY packages/base/ packages/base/
COPY packages/base-dev/ packages/base-dev/
COPY packages/installer/ packages/installer/
COPY packages/scaffold/ packages/scaffold/
COPY packages/starter/ packages/starter/
COPY benchmarks/starter/ /tmp/bench-starter/

WORKDIR /src/packages/starter

ARG TWENTYTWENTYFIVE_VERSION=1.5

# The starter keeps no composer.lock. benchmarks/starter/composer.lock pins
# every version; setup.sh writes it on the first build and reuses it after.
RUN set -eu; \
    version="$(sed -n 's/.*"version": "\(.*\)".*/\1/p' package.json)"; \
    for package in foehn:foehn foehn-base:base foehn-base-dev:base-dev foehn-installer:installer foehn-scaffold:scaffold; do \
        name="${package%%:*}"; directory="${package##*:}"; \
        composer config "repositories.$name" "{\"type\":\"path\",\"url\":\"../$directory\",\"options\":{\"symlink\":false,\"versions\":{\"studiometa/$name\":\"$version\"}}}"; \
    done; \
    composer config --json extra.installer-paths.'web/wp-content/themes/{$name}/' '["type:wordpress-theme"]'; \
    composer require --no-update "wpackagist-theme/twentytwentyfive:$TWENTYTWENTYFIVE_VERSION"; \
    if [ -f /tmp/bench-starter/composer.lock ]; then cp /tmp/bench-starter/composer.lock composer.lock; fi; \
    composer install --no-dev --optimize-autoloader --no-interaction --no-progress; \
    test -f web/wp-config.php; \
    test -d web/wp-content/themes/twentytwentyfive; \
    rm -f .env

###############################################################################
# The site.
###############################################################################
FROM ${RUNTIME_IMAGE}

# OPcache for production: never stat a file again. The runtime image keeps
# webdevops' default (`validate_timestamps=On`, `revalidate_freq=2`), so this
# file is the one setting the benchmark adds. scenario.sh restarts PHP-FPM
# after each change of files.
COPY benchmarks/php/zz-bench-opcache.ini /usr/local/etc/php/conf.d/zz-bench-opcache.ini

WORKDIR /app

COPY --from=vendor /src/packages/starter/ /app/
COPY --from=assets /src/packages/starter/theme/dist/ /app/theme/dist/
COPY benchmarks/wp/ /opt/bench/
# The `timber` scenario: the starter's pages with Timber alone, no Føhn.
COPY benchmarks/themes/timber-baseline/ /app/web/wp-content/themes/timber-baseline/

# As the Docker image guide says: the code belongs to root, and only what is
# written at runtime belongs to `application`.
RUN mkdir -p web/wp-content/cache web/wp-content/uploads \
    && chown -R root:root /app \
    && chown -R application:application web/wp-content/cache web/wp-content/uploads
