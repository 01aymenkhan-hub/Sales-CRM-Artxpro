# ==============================================================================
# Stage 1: Install PHP Composer dependencies (production only)
# ==============================================================================
FROM composer:2 AS composer_deps

WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --no-progress \
    --prefer-dist \
    --no-scripts \
    --ignore-platform-reqs

# ==============================================================================
# Stage 2: Build Vite + Tailwind CSS v4 frontend assets
# ==============================================================================
FROM node:22-alpine AS frontend_assets

WORKDIR /app
COPY package.json package-lock.json vite.config.js ./
RUN npm ci

COPY resources ./resources
COPY public ./public
# Provide Laravel pagination Blade views scanned by @source in resources/css/app.css
COPY --from=composer_deps /app/vendor/laravel/framework/src/Illuminate/Pagination/resources/views \
    ./vendor/laravel/framework/src/Illuminate/Pagination/resources/views

RUN npm run build

# ==============================================================================
# Stage 3: Production PHP 8.3 + Apache runtime (Render-ready)
# ==============================================================================
FROM php:8.3-apache-bookworm AS runtime

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
ENV COMPOSER_ALLOW_SUPERUSER=1

# Install system libraries & required PHP extensions (MySQL, PostgreSQL, PhpSpreadsheet, Web Push VAPID)
RUN apt-get update && apt-get install -y --no-install-recommends \
        git \
        unzip \
        curl \
        libpq-dev \
        libzip-dev \
        libpng-dev \
        libjpeg62-turbo-dev \
        libfreetype6-dev \
        libwebp-dev \
        libgmp-dev \
        libicu-dev \
        libonig-dev \
        libxml2-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j$(nproc) \
        pdo_mysql \
        pdo_pgsql \
        zip \
        gd \
        gmp \
        bcmath \
        intl \
        opcache \
        pcntl \
    && a2enmod rewrite headers expires \
    && rm -rf /var/lib/apt/lists/*

# Copy Composer binary for final optimized autoloader & package discovery
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Configure Apache vhost and production PHP settings
COPY docker/apache/000-default.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php/production.ini /usr/local/etc/php/conf.d/99-production.ini

WORKDIR /var/www/html

# Copy application source, Composer vendor tree, and compiled Vite assets
COPY . .
COPY --from=composer_deps /app/vendor ./vendor
COPY --from=frontend_assets /app/public/build ./public/build

# Ensure required storage directories exist, optimize autoloader, and discover packages
RUN mkdir -p \
        storage/app/private \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && composer dump-autoload --optimize --no-dev --no-interaction \
    && php artisan package:discover --ansi \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwx storage bootstrap/cache

# Install container entrypoint (strip CRLF safely for Windows-authored clones)
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/entrypoint.sh && chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 10000

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
