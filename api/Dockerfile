# syntax=docker/dockerfile:1
#
# Prodmee API production image (P0-03). Built and smoke-tested in CI (job `image`); never pushed
# to a registry in phase 0. Base images are pinned by tag and digest.
#
#   docker build -t prodmee-api api/
#   docker run --env-file <settings> prodmee-api [web|worker|migrate|artisan <command>]
#
# Configuration comes only from environment variables: no .env, no secrets in the image.

ARG COMPOSER_IMAGE=composer:2.11.2@sha256:5bcb28b8d0edc4091125f8218f9d088f998bdfc843f8fbb9a4beb4dcd8625684
ARG RUNTIME_IMAGE=dunglas/frankenphp:1.13.5-php8.4.27-trixie@sha256:08af88488ce218936d530b80f6f55dc2afe4d0d91f13f9e6ae350a9e7752128e

# ---------------------------------------------------------------------------------------------
# Stage 1: production PHP dependencies only.
# ---------------------------------------------------------------------------------------------
FROM ${COMPOSER_IMAGE} AS vendor
WORKDIR /app

# Dependencies first, so a code change does not reinstall them (layer cache).
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction \
        --no-progress --ignore-platform-reqs

COPY . .
# The image build folder (docker/: php.ini, Caddyfile, entrypoint) is copied into the runtime
# stage to its own paths below; it must not also sit in /app (P0-03 workflow review, W1).
RUN rm -rf docker
# post-autoload-dump runs `artisan package:discover`, which boots the application: a config file
# that needs a dev package fails the build here (P0-03, S1). Horizon requires ext-pcntl and
# ext-posix (P1-05): this Composer stage lacks them, the runtime stage has them; smoke-image.sh
# check 6 asserts they are loaded there and check 5 that Horizon runs.
RUN composer dump-autoload --optimize --classmap-authoritative --no-dev --no-interaction \
        --ignore-platform-req=ext-pcntl --ignore-platform-req=ext-posix

# Dev-package guard: the image must never contain require-dev packages (Pest, Larastan, Scramble…).
RUN php -r '$i = require "vendor/composer/installed.php"; \
        $dev = array_keys(array_filter($i["versions"], fn ($p) => $p["dev_requirement"] ?? false)); \
        if (($i["root"]["dev"] ?? true) || $dev !== []) { \
            fwrite(STDERR, "Dev packages in the production image: ".implode(", ", $dev ?: ["(root installed with dev)"])."\n"); \
            exit(1); \
        } \
        echo "Dev-package guard: ".count($i["versions"])." packages, none dev-only.\n";'

# ---------------------------------------------------------------------------------------------
# Stage 2: runtime. FrankenPHP (Caddy with PHP built in), one process, non-root.
# ---------------------------------------------------------------------------------------------
FROM ${RUNTIME_IMAGE} AS runtime

# Safe defaults; everything else must be provided at run time (see the entrypoint).
ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    LOG_LEVEL=info

# Staging S-01, Q12 = A (TD-009): Debian's security updates at build time, so the image scan finds no
# HIGH or CRITICAL vulnerability that has a fix. The image therefore depends on the build date (a
# rebuild of the same commit can differ); TD-082 moves to a newer pinned base image when one has them.
# P2-06 C-S3 (D-C4, DC-1, clearance item 11): poppler-utils (GPL), called by the worker as a separate
# process (pdfinfo, pdftotext, pdftoppm; never linked), its Debian trixie version pinned.
# 2026-12-05 (Pedram's ruling): APT_REFRESH changes this layer's cache key. CI passes the day's date,
# so a cached build re-runs the upgrade once a day and takes Debian's fixes (a cached layer had kept
# OpenSSL 3.5.9 after 3.5.10 shipped). A build without a cache (the deploy) always runs it anyway.
ARG APT_REFRESH=none
RUN echo "packages refreshed: ${APT_REFRESH}" \
    && apt-get update \
    && apt-get upgrade -y --no-install-recommends \
    && apt-get install -y --no-install-recommends poppler-utils=25.03.0-5+deb13u4 \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

RUN install-php-extensions pdo_pgsql redis opcache intl pcntl gd exif \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && useradd --uid 10001 --user-group --no-create-home --shell /usr/sbin/nologin app \
    # The app listens on 8080 and needs no capability to bind a low port.
    && setcap -r /usr/local/bin/frankenphp \
    && mkdir -p /data/caddy /config/caddy \
    && chown -R app:app /data /config

COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-prodmee.ini"
COPY docker/Caddyfile /etc/frankenphp/Caddyfile
COPY --chmod=0755 docker/entrypoint.sh /usr/local/bin/prodmee-entrypoint

WORKDIR /app
# Application files stay owned by root (read-only to the app user); only storage/ and
# bootstrap/cache/ are writable by it.
COPY --from=vendor /app /app
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views \
        storage/logs bootstrap/cache \
    && chown -R app:app storage bootstrap/cache

# Every PHP extension the production dependencies require is present (composer is mounted for
# this check only and is not left in the image).
RUN --mount=type=bind,from=vendor,source=/usr/bin/composer,target=/usr/local/bin/composer \
    composer check-platform-reqs --no-dev --no-interaction

USER app
EXPOSE 8080
# The base image's HEALTHCHECK polls Caddy's admin port, which is off here; it would mark a healthy
# container unhealthy. Health is the orchestrator's job, through /api/v1/live (P0-03, T6).
HEALTHCHECK NONE
ENTRYPOINT ["/usr/local/bin/prodmee-entrypoint"]
CMD ["web"]
