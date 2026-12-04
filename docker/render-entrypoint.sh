#!/usr/bin/env bash
set -e

PORT="${PORT:-10000}"

# Bind Apache to Render's dynamic $PORT
sed -ri "s/Listen 80/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

# Ensure storage & cache permissions
mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

# Ensure public/storage symlink exists
rm -rf public/storage
php artisan storage:link --force || true

# Generate Passport encryption keys if not provided via env vars or existing files
if [ -z "${PASSPORT_PRIVATE_KEY:-}" ] && [ ! -f storage/oauth-private.key ]; then
    php artisan passport:keys --force
    chown www-data:www-data storage/oauth-private.key storage/oauth-public.key
    chmod 600 storage/oauth-private.key storage/oauth-public.key
fi

# Run migrations automatically if enabled
if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    php artisan migrate --force
fi

# Run database seeders automatically if enabled (all seeders are idempotent)
if [ "${RUN_SEEDERS:-false}" = "true" ]; then
    php artisan db:seed --force
fi

# Ensure Passport personal access client exists for the 'users' provider
if [ "${RUN_MIGRATIONS:-false}" = "true" ] || [ "${RUN_SEEDERS:-false}" = "true" ]; then
    HAS_CLIENT=$(php -r '
        require "vendor/autoload.php";
        $app = require "bootstrap/app.php";
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        try {
            $exists = Illuminate\Support\Facades\DB::table("oauth_clients")
                ->where("provider", "users")
                ->where("grant_types", "like", "%personal_access%")
                ->exists();
            echo $exists ? "1" : "0";
        } catch (Throwable $e) {
            echo "0";
        }
    ')

    if [ "${HAS_CLIENT}" != "1" ]; then
        php artisan passport:client --personal --provider=users --name="Personal Access Client" --no-interaction || true
    fi
fi

# Cache Laravel & Filament config/routes/views for production
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan filament:optimize || true

exec apache2-foreground
