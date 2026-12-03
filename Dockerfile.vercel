# Laravel 13 / PHP 8.3 image for Vercel's Container runtime.
#
# Vercel builds this file, runs the image as a Function, and routes all
# traffic to it on port 80. The runtime filesystem is READ-ONLY except for
# /tmp, so Apache's run/log dirs and every Laravel cache point at /tmp.
#
# Keep this file in sync with ./Dockerfile (identical content).

FROM php:8.3-apache

# System packages + the PHP extensions this app declares/uses.
# mbstring/opcache/xml/openssl etc. are already compiled into the official
# image; only the missing extensions are installed here.
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git unzip libzip-dev libicu-dev libpq-dev \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_mysql pdo_pgsql bcmath intl zip \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

# Apache must write its PID/lock/runtime files somewhere writable (the root FS
# is read-only). Logs deliberately stay in the base image's /var/log/apache2,
# whose entries are symlinks to /dev/stdout and /dev/stderr, so Vercel's
# runtime logs receive them.
ENV APACHE_RUN_DIR=/tmp/apache2 \
    APACHE_PID_FILE=/tmp/apache2/apache2.pid \
    APACHE_LOCK_DIR=/tmp/apache2

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1

WORKDIR /var/www/html

# Dependencies first, so code changes reuse this layer.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-autoloader --no-scripts \
        --prefer-dist --no-interaction --no-progress

# Application code.
COPY . .

# Vercel's container builder does not consistently honor .dockerignore, so it
# can copy the local .env, vendor/, node_modules/ and .git into the context.
# Strip them explicitly: secrets must never be baked into an image, and local
# artifacts must not override the Linux dependencies installed above.
RUN rm -rf .git .vercel node_modules vendor \
    && find . -maxdepth 1 -name '.env*' ! -name '.env.example' -delete

# Finish the autoloader cleanly. Do NOT cache config here: env vars are
# injected by Vercel at runtime, so caching at build time would bake empty
# values in.
RUN composer install --no-dev --optimize-autoloader --no-interaction --no-progress

# Serve from public/ instead of the default document root.
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' \
        /etc/apache2/sites-available/*.conf \
        /etc/apache2/apache2.conf \
        /etc/apache2/conf-available/*.conf

# Runtime caches on the writable /tmp. The package manifest baked into
# bootstrap/cache at build time is reused (it is only read at runtime).
ENV VIEW_COMPILED_PATH=/tmp/laravel/views \
    APP_CONFIG_CACHE=/tmp/laravel/cache/config.php \
    APP_ROUTES_CACHE=/tmp/laravel/cache/routes-v7.php \
    LOG_CHANNEL=stderr

COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

EXPOSE 80

# The base image's docker-php-entrypoint execs this; it starts Apache itself.
CMD ["docker-entrypoint.sh"]
