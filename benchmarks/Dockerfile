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

# WP Super Cache for the `wpsc-php` scenario, from wordpress.org, at one exact
# version and checksum. It stays inactive in the other scenarios: scenario.sh
# activates it. Not in composer.json, so that the shared composer.lock does not
# change.
ARG WP_SUPER_CACHE_VERSION=3.1.7
ARG WP_SUPER_CACHE_SHA256=5625949208581a64fae7f7815983e1a94567b871dce62fed334f374fee8a3d45
RUN set -eu; \
    curl -fsSLo /tmp/wp-super-cache.zip "https://downloads.wordpress.org/plugin/wp-super-cache.$WP_SUPER_CACHE_VERSION.zip"; \
    echo "$WP_SUPER_CACHE_SHA256  /tmp/wp-super-cache.zip" | sha256sum -c -; \
    unzip -q /tmp/wp-super-cache.zip -d web/wp-content/plugins; \
    rm /tmp/wp-super-cache.zip; \
    grep -q "Version: $WP_SUPER_CACHE_VERSION" web/wp-content/plugins/wp-super-cache/wp-cache.php

###############################################################################
# The `sage` scenario: the starter's pages with Sage 11 and Acorn. As in a Sage
# install, the theme keeps its own Composer dependencies in its own vendor/,
# at the versions of its composer.lock.
###############################################################################
FROM ${RUNTIME_IMAGE} AS sage

COPY benchmarks/themes/sage/ /src/sage/
WORKDIR /src/sage
RUN composer install --no-dev --optimize-autoloader --no-interaction --no-progress --no-scripts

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
# The `php-baseline` scenario: the same pages in plain PHP templates, no Timber.
COPY benchmarks/themes/php-baseline/ /app/web/wp-content/themes/php-baseline/
# The `sage` scenario: the same pages with Sage and Acorn, in Blade views.
COPY --from=sage /src/sage/ /app/web/wp-content/themes/sage/

# As the Docker image guide says: the code belongs to root, and only what is
# written at runtime belongs to `application`.
RUN mkdir -p web/wp-content/cache web/wp-content/uploads \
    && chown -R root:root /app \
    && chown -R application:application web/wp-content/cache web/wp-content/uploads
