#!/bin/sh
set -e

# Default tuning for PHP-FPM (safe for 512MB containers; override via ENV)
PHP_FPM_PM="${PHP_FPM_PM:-dynamic}"
PHP_FPM_MAX_CHILDREN="${PHP_FPM_MAX_CHILDREN:-8}"
PHP_FPM_START_SERVERS="${PHP_FPM_START_SERVERS:-2}"
PHP_FPM_MIN_SPARE_SERVERS="${PHP_FPM_MIN_SPARE_SERVERS:-1}"
PHP_FPM_MAX_SPARE_SERVERS="${PHP_FPM_MAX_SPARE_SERVERS:-3}"
PHP_FPM_MAX_REQUESTS="${PHP_FPM_MAX_REQUESTS:-1000}"

# Defaults for supervisord child toggles
export RUN_HORIZON="${RUN_HORIZON:-true}"
export RUN_SCHEDULER="${RUN_SCHEDULER:-true}"

FPM_CONF="/usr/local/etc/php-fpm.d/zz-netsight.conf"
{
    echo "[www]"
    echo "pm = ${PHP_FPM_PM}"
    echo "pm.max_children = ${PHP_FPM_MAX_CHILDREN}"
    echo "pm.max_requests = ${PHP_FPM_MAX_REQUESTS}"
    if [ "${PHP_FPM_PM}" = "dynamic" ]; then
        echo "pm.start_servers = ${PHP_FPM_START_SERVERS}"
        echo "pm.min_spare_servers = ${PHP_FPM_MIN_SPARE_SERVERS}"
        echo "pm.max_spare_servers = ${PHP_FPM_MAX_SPARE_SERVERS}"
    fi
} > "${FPM_CONF}"

# Ensure persistent volume directories exist with safe ownership
mkdir -p \
    /var/www/html/storage/app/geoip \
    /var/www/html/storage/app/private \
    /var/www/html/storage/app/public \
    /var/www/html/storage/framework/cache/data \
    /var/www/html/storage/framework/sessions \
    /var/www/html/storage/framework/views \
    /var/www/html/storage/logs \
    /var/www/html/bootstrap/cache

chown www-data:www-data \
    /var/www/html/storage \
    /var/www/html/storage/app \
    /var/www/html/storage/app/private \
    /var/www/html/storage/app/public \
    /var/www/html/storage/logs \
    /var/www/html/bootstrap/cache || true

chown -R www-data:www-data \
    /var/www/html/storage/framework \
    /var/www/html/bootstrap/cache || true

if [ -f /var/www/html/storage/app/license.key ]; then
    chown www-data:www-data /var/www/html/storage/app/license.key || true
    chmod 640 /var/www/html/storage/app/license.key || true
fi

exec "$@"
