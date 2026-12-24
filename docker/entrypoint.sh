#!/usr/bin/env bash
set -e

cd /var/www/html

# 1. Bind Apache dynamically to Render's injected PORT (defaults to 10000)
PORT="${PORT:-10000}"
sed -ri "s/Listen [0-9]+/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

# 2. Ensure storage directories exist & are writable (important when Render Persistent Disk is mounted on /var/www/html/storage)
mkdir -p \
    storage/app/private/deal_receipts \
    storage/app/private/whatsapp_media \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

chown -R www-data:www-data storage bootstrap/cache
chmod -R ug+rwx storage bootstrap/cache

# Ensure public/storage symlink exists
if [ ! -L public/storage ]; then
    php artisan storage:link --force >/dev/null 2>&1 || true
fi

# 3. Auto-derive APP_URL from Render's RENDER_EXTERNAL_URL if APP_URL is not explicitly set
if [ -z "${APP_URL:-}" ] && [ -n "${RENDER_EXTERNAL_URL:-}" ]; then
    export APP_URL="${RENDER_EXTERNAL_URL}"
fi

# 4. Validate APP_KEY is set before booting Laravel
if [ -z "${APP_KEY:-}" ]; then
    echo "WARNING: APP_KEY is not set! Generate one with 'php artisan key:generate --show' and add it in Render Environment Variables." >&2
fi

# 5. Cache fresh production config, routes, and Blade views
php artisan config:clear >/dev/null 2>&1 || true
php artisan config:cache
php artisan route:cache
php artisan view:cache

# 6. Run idempotent database migrations (and optional initial / demo seeding) when enabled
if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    echo "Running database migrations..."
    php artisan migrate --force --no-interaction
fi

if [ "${RUN_SEEDER:-false}" = "true" ]; then
    echo "Running idempotent base seeder..."
    php artisan db:seed --force --no-interaction
fi

if [ "${RUN_DEMO_SEEDER:-false}" = "true" ]; then
    echo "Running idempotent DayShiftDemoSeeder..."
    php artisan db:seed --class=DayShiftDemoSeeder --force --no-interaction
fi

# 7. Ensure Apache (www-data) owns all files written during cache/migration/seeding steps
chown -R www-data:www-data storage bootstrap/cache
chmod -R ug+rwx storage bootstrap/cache

# 8. Optional embedded queue worker & scheduler (ideal for single-service Render deployment)
# Set RUN_EMBEDDED_WORKER=false if running dedicated Render Background Worker & Cron Job services.
if [ "${RUN_EMBEDDED_WORKER:-true}" = "true" ]; then
    echo "Starting embedded Laravel queue worker & scheduler..."
    (
        while true; do
            su -s /bin/sh www-data -c "php /var/www/html/artisan queue:work --sleep=3 --tries=3 --timeout=90 --max-time=3600" || true
            sleep 3
        done
    ) &

    (
        while true; do
            su -s /bin/sh www-data -c "php /var/www/html/artisan schedule:run --no-interaction" >/dev/null 2>&1 || true
            sleep 60
        done
    ) &
fi

echo "Starting Apache on port ${PORT}..."
exec apache2-foreground
