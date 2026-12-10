# syntax=docker/dockerfile:1.7
# PHP-FPM image for the ERP application (web, queue workers and scheduler use the same image).

ARG PHP_VERSION=8.4

FROM php:${PHP_VERSION}-fpm-bookworm AS base

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN install-php-extensions \
        bcmath \
        exif \
        gd \
        intl \
        opcache \
        pcntl \
        pdo_mysql \
        redis \
        zip \
    && apt-get update \
    && apt-get install -y --no-install-recommends git unzip default-mysql-client \
    && rm -rf /var/lib/apt/lists/*

COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-erp.ini

WORKDIR /var/www/html

# ---------------------------------------------------------------------------
# Development image: source is bind-mounted, Xdebug available on demand.
# ---------------------------------------------------------------------------
FROM base AS development

RUN install-php-extensions xdebug
COPY docker/php/xdebug.ini /usr/local/etc/php/conf.d/99-xdebug.ini

# Node.js for the Vite dev server and asset builds. It runs in this image (not a plain Node image)
# because the Wayfinder Vite plugin calls `php artisan wayfinder:generate` during builds.
COPY --from=node:24-bookworm-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:24-bookworm-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx \
    && node --version && npm --version \
    # The repository is bind-mounted from the host, so its owner differs from the container user.
    && git config --system --add safe.directory /var/www/html

# Match the host user so files created in the container stay editable on the host.
ARG UID=1000
ARG GID=1000
RUN groupmod -o -g ${GID} www-data && usermod -o -u ${UID} -g ${GID} www-data \
    && mkdir -p /var/www/html/vendor /var/www/html/node_modules /tmp/composer /tmp/npm \
    && chown -R www-data:www-data /var/www/html /tmp/composer /tmp/npm

# A new named volume mounted at vendor/ inherits the ownership set above.
ENV COMPOSER_HOME=/tmp/composer \
    npm_config_cache=/tmp/npm \
    npm_config_update_notifier=false \
    XDG_CONFIG_HOME=/tmp/xdg

USER www-data

# The production stage (immutable image with vendor + built assets) is added in Phase 6.
