#!/bin/sh
set -e

# Vercel containers have a read-only root filesystem; only /tmp is writable.
mkdir -p /tmp/apache2 /tmp/apache2/socks /tmp/laravel/views /tmp/laravel/cache
chown -R www-data:www-data /tmp/apache2 /tmp/laravel

# Build the runtime caches from the environment Vercel injects. All cache
# paths are redirected to /tmp via APP_*_CACHE / VIEW_COMPILED_PATH.
php artisan config:cache
php artisan route:cache || true
php artisan view:cache || true

# First deploy only: set RUN_MIGRATIONS=true in Vercel, deploy once, then
# remove it. On later deploys run migrations from a machine that can reach
# the database (see docs/VERCEL_DEPLOYMENT.md).
if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    php artisan migrate --force

    if [ "${RUN_SEEDERS:-false}" = "true" ]; then
        php artisan db:seed --force
    fi
fi

exec apache2-foreground
