
# Stage 1: Build frontend assets
FROM node:26-bookworm-slim AS frontend

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci

COPY . .
RUN npm run build


# Stage 2: Laravel production image
FROM php:8.4.27-fpm-bookworm AS app

# Install system libraries and PHP extensions
RUN apt-get update && apt-get install -y --no-install-recommends \
    git \
    unzip \
    libicu-dev \
    libzip-dev \
    libpng-dev \
    libonig-dev \
    && docker-php-ext-install -j$(nproc) \
        bcmath \
        gd \
        intl \
        mbstring \
        pdo_mysql \
        pcntl \
        opcache \
        zip \
    && rm -rf /var/lib/apt/lists/*

# Install Composer
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /var/www/html

# Copy Laravel application
COPY . .

# Git records the executable bit, not build-context group-write permissions.
# Keep migration files deterministic and non-writable by the application user.
RUN find database/migrations -type d -exec chmod 0755 {} + \
    && find database/migrations -type f -exec chmod 0644 {} +

# Install production dependencies
RUN composer install \
    --no-dev \
    --prefer-dist \
    --no-interaction \
    --no-progress \
    --optimize-autoloader \
    --no-scripts

# Discover Laravel packages
RUN php artisan package:discover --ansi

# Copy compiled frontend assets
COPY --from=frontend /app/public/build ./public/build

# Prepare writable directories
RUN mkdir -p \
    storage/framework/cache \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache

USER www-data

EXPOSE 9000

CMD ["php-fpm"]


# Stage 3: Production Nginx
FROM nginx:stable-alpine AS web

WORKDIR /var/www/html

# Copy Laravel public files and compiled Vite assets
COPY --from=app /var/www/html/public ./public

# Expose Laravel public uploads through Nginx
RUN ln -s /var/www/html/storage/app/public /var/www/html/public/storage

# Copy Nginx configuration
COPY docker/nginx/safe-logging.conf /etc/nginx/conf.d/00-bunyan-safe-logging.conf
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf

EXPOSE 80
