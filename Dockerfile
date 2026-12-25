# syntax=docker/dockerfile:1

###########################################
# Stage 1: Composer dependencies
###########################################
FROM composer:2@sha256:5b2137f112f939a92788ceb5e55f54859d9dbf467a44037cf7760bdda949f365 AS composer

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --no-scripts \
    --no-autoloader \
    --prefer-dist \
    --ignore-platform-reqs

###########################################
# Stage 2: Build frontend assets
###########################################
FROM node:26-alpine@sha256:6bd9ab43c0ec0190ca7b2d193906cb8b7edf6e7f4afa43ddeccd6452710bffb5 AS frontend

WORKDIR /app

# Corepack is gone from Node 25+, and letting pnpm fetch its own pinned version
# needs glibc, so install the exact version package.json already pins.
COPY package.json pnpm-lock.yaml pnpm-workspace.yaml ./
RUN npm install -g "$(node -p 'require("./package.json").packageManager')" \
    && pnpm install --frozen-lockfile --ignore-scripts

# Copy source files needed for build
COPY vite.config.js ./
COPY resources ./resources
COPY public ./public
COPY app ./app
COPY packages ./packages

# Filament themes import vendor CSS and scan vendor views
RUN --mount=type=bind,from=composer,source=/app/vendor,target=/app/vendor \
    pnpm run build

###########################################
# Stage 3: Production image
###########################################
FROM serversideup/php:8.5.14-fpm-nginx@sha256:af86b2abe249e58f203436b2cc165f803734c5cdfd085d46788bc2485f33a181 AS production

LABEL org.opencontainers.image.title="Relaticle CRM"
LABEL org.opencontainers.image.description="Modern, open-source CRM platform"
LABEL org.opencontainers.image.source="https://github.com/Relaticle/relaticle"

# Switch to root to install dependencies
USER root

# Install required PHP extensions
RUN install-php-extensions intl exif gd imagick bcmath

# Install PostgreSQL client for health checks
RUN apt-get update \
    && apt-get install -y --no-install-recommends postgresql-client \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Switch back to www-data
USER www-data

WORKDIR /var/www/html

# Copy application source
COPY --chown=www-data:www-data . .

# Copy vendor from composer stage
COPY --chown=www-data:www-data --from=composer /app/vendor ./vendor

# Copy built frontend assets
COPY --chown=www-data:www-data --from=frontend /app/public/build ./public/build

# Serve Reverb's websocket from the app's own origin, so the browser needs no second
# host, port or certificate. The upstream is resolved per request: the app boots
# without a reverb service, and the chat then settles each turn over HTTP.
COPY --chown=www-data:www-data <<'NGINX' /etc/nginx/server-opts.d/reverb.conf
location /reverb/app/ {
    resolver 127.0.0.11 valid=10s ipv6=off;
    set $reverb http://reverb:8080;
    rewrite ^/reverb(/.*)$ $1 break;
    proxy_pass $reverb;
    proxy_http_version 1.1;
    proxy_set_header Host $http_host;
    proxy_set_header Scheme $scheme;
    proxy_set_header SERVER_PORT $server_port;
    proxy_set_header REMOTE_ADDR $remote_addr;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "Upgrade";
}
NGINX

# Generate optimized autoloader
RUN composer dump-autoload --optimize --no-dev

# Create storage directories
RUN mkdir -p \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

# When a PaaS mounts a root-owned volume and boots with UID 0 (such as Railway
# with RAILWAY_RUN_UID=0), fix storage ownership before Laravel automations run;
# serversideup/php still drops nginx and php-fpm workers to www-data.
COPY --chmod=755 <<'SH' /etc/entrypoint.d/05-relaticle-storage-permissions.sh
#!/bin/sh
set -e

if [ "$(id -u)" -ne 0 ]; then
    exit 0
fi

APP_DIR="${APP_BASE_DIR:-/var/www/html}"

mkdir -p \
    "$APP_DIR/storage/app/public" \
    "$APP_DIR/storage/framework/cache/data" \
    "$APP_DIR/storage/framework/sessions" \
    "$APP_DIR/storage/framework/views" \
    "$APP_DIR/storage/logs" \
    "$APP_DIR/bootstrap/cache"

chown -R www-data:www-data "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"
SH

# Bootstrap Passport RSA keys on first boot when env keys and key files are absent,
# so REST API and MCP OAuth work on Docker and PaaS without a manual artisan step.
# They live in the storage/app volume: new keys on each upgrade would refuse every issued access token.
COPY --chmod=755 <<'SH' /etc/entrypoint.d/55-relaticle-passport.sh
#!/bin/sh
set -e

if [ "${DISABLE_DEFAULT_CONFIG:-false}" = "true" ] || [ "${AUTORUN_ENABLED:-false}" = "false" ]; then
    exit 0
fi

APP_DIR="${APP_BASE_DIR:-/var/www/html}"
PRIVATE_KEY="$APP_DIR/storage/oauth-private.key"
PUBLIC_KEY="$APP_DIR/storage/oauth-public.key"
KEY_DIR="$APP_DIR/storage/app/passport"

if [ -z "${PASSPORT_PRIVATE_KEY:-}" ] || [ -z "${PASSPORT_PUBLIC_KEY:-}" ]; then
    if [ ! -s "$PRIVATE_KEY" ] || [ ! -s "$PUBLIC_KEY" ]; then
        # A volume www-data cannot write to must not stop the boot: the keys then stay in the container.
        if mkdir -p -m 700 "$KEY_DIR" 2>/dev/null && [ -w "$KEY_DIR" ]; then
            ln -sf "$KEY_DIR/oauth-private.key" "$PRIVATE_KEY"
            ln -sf "$KEY_DIR/oauth-public.key" "$PUBLIC_KEY"
        else
            rm -f "$PRIVATE_KEY" "$PUBLIC_KEY"
        fi

        if [ ! -s "$PRIVATE_KEY" ] || [ ! -s "$PUBLIC_KEY" ]; then
            php "$APP_DIR/artisan" passport:keys --force --no-interaction
        fi

        chmod 600 "$PRIVATE_KEY" "$PUBLIC_KEY" || true
    fi
fi

# 50-laravel-automations.sh may have written caches or logs as root under UID 0.
if [ "$(id -u)" -eq 0 ]; then
    chown -R www-data:www-data "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"
fi
SH

# Default environment for serversideup/php Laravel automations
ENV AUTORUN_ENABLED=true
ENV AUTORUN_LARAVEL_STORAGE_LINK=true
ENV AUTORUN_LARAVEL_MIGRATION=true
ENV AUTORUN_LARAVEL_MIGRATION_ISOLATION=true
ENV AUTORUN_LARAVEL_CONFIG_CACHE=true
ENV AUTORUN_LARAVEL_ROUTE_CACHE=true
ENV AUTORUN_LARAVEL_VIEW_CACHE=true
ENV AUTORUN_LARAVEL_EVENT_CACHE=true
ENV AUTORUN_LARAVEL_OPTIMIZE=false
# Web and workers must share one cache: the turn marker, the cancel flag and locks live there.
ENV CACHE_STORE=redis
ENV PHP_OPCACHE_ENABLE=1
ENV SSL_MODE=off

# A worker container runs its artisan command as PID 1 and no nginx, so the base image's
# HTTP check alone would mark Horizon, the scheduler and Reverb unhealthy on hosts that cannot override it.
COPY --chmod=755 <<'SH' /usr/local/bin/healthcheck-relaticle
#!/bin/sh
case "$(tr '\0' ' ' < /proc/1/cmdline)" in
    *horizon*) exec healthcheck-horizon ;;
    *schedule:work*) exec healthcheck-schedule ;;
    *reverb:start*) exec healthcheck-reverb ;;
    *queue:work*) exec healthcheck-queue ;;
esac
exec curl --insecure --silent --location --show-error --fail "http://localhost:${NGINX_HTTP_PORT}${HEALTHCHECK_PATH}"
SH

HEALTHCHECK --interval=10s --timeout=3s --start-period=60s --start-interval=3s --retries=3 \
    CMD ["healthcheck-relaticle"]

EXPOSE 8080

# Last, so a new release tag invalidates no cached layer above it. Empty for local builds.
ARG APP_VERSION=
ENV APP_VERSION=${APP_VERSION}
