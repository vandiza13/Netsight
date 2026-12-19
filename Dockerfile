# =============================================================================
# NETSIGHT v2.1 - Multi-Stage Dockerfile
# =============================================================================

# ---------------------------------------------------------------------------
# Stage 1: Composer Dependencies
# ---------------------------------------------------------------------------
FROM composer:2 AS composer-deps

WORKDIR /app

COPY composer.json composer.lock ./
COPY packages/ ./packages/

RUN composer install \
    --no-dev \
    --no-scripts \
    --no-autoloader \
    --prefer-dist \
    --no-interaction \
    --ignore-platform-reqs



# ---------------------------------------------------------------------------
# Stage 2: Final Production Image
# ---------------------------------------------------------------------------
FROM php:8.4-fpm-alpine AS final

ARG APP_VERSION=1.9.0

LABEL maintainer="NETSIGHT Team"
LABEL version="${APP_VERSION}"
LABEL org.opencontainers.image.version="${APP_VERSION}"

ENV APP_VERSION="${APP_VERSION}" \
    RUN_HORIZON="true" \
    RUN_SCHEDULER="true" \
    PHP_FPM_PM="dynamic" \
    PHP_FPM_MAX_CHILDREN="8" \
    PHP_FPM_START_SERVERS="2" \
    PHP_FPM_MIN_SPARE_SERVERS="1" \
    PHP_FPM_MAX_SPARE_SERVERS="3" \
    PHP_FPM_MAX_REQUESTS="1000"

# Install system dependencies
RUN apk add --no-cache \
    postgresql-dev \
    gmp-dev \
    icu-dev \
    linux-headers \
    supervisor \
    net-snmp-dev \
    $PHPIZE_DEPS

# Install PHP extensions
RUN docker-php-ext-install \
    pdo_pgsql \
    pgsql \
    pcntl \
    sockets \
    gmp \
    bcmath \
    intl \
    snmp

# Install Redis extension via PECL
RUN pecl install redis \
    && docker-php-ext-enable redis

# Clean up build dependencies
RUN apk del $PHPIZE_DEPS linux-headers \
    && rm -rf /var/cache/apk/* /tmp/pear

WORKDIR /var/www/html

# Copy Composer vendor directory from stage 1
COPY --from=composer-deps /app/vendor ./vendor

# Copy compiled frontend assets from build context
COPY public/build ./public/build

# Copy entire application
COPY . .

# Ensure local .env is never included in the production image
RUN rm -f .env

# Copy composer binary from composer image
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Regenerate optimized autoloader with full application classes
RUN composer dump-autoload --optimize --no-dev --classmap-authoritative

# Copy supervisord configuration and runtime entrypoint
COPY docker/supervisord.conf /etc/supervisord.conf
COPY docker/entrypoint-app.sh /usr/local/bin/entrypoint-app.sh
RUN sed -i 's/\r$//' /usr/local/bin/entrypoint-app.sh /etc/supervisord.conf \
    && chmod +x /usr/local/bin/entrypoint-app.sh

# Set proper permissions
RUN mkdir -p /var/www/html/storage/app/geoip \
             /var/www/html/storage/app/private \
             /var/www/html/storage/app/public \
             /var/www/html/storage/framework/cache/data \
             /var/www/html/storage/framework/sessions \
             /var/www/html/storage/framework/views \
             /var/www/html/storage/logs \
             /var/www/html/bootstrap/cache \
    && chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache \
    && chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

EXPOSE 9000

ENTRYPOINT ["/usr/local/bin/entrypoint-app.sh"]
CMD ["supervisord", "-c", "/etc/supervisord.conf"]
