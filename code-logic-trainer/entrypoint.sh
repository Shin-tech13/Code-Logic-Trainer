#!/bin/bash
set -e

echo "Preparing Laravel writable directories..."
mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
chmod -R u+rwX,g+rwX storage bootstrap/cache

echo "Running database migrations and seeders..."
su -s /bin/sh www-data -c 'php artisan migrate --force --seed'

if [ -n "${SUPER_ADMIN_EMAIL:-}" ] && [ -n "${SUPER_ADMIN_PASSWORD:-}" ]; then
    echo "Ensuring the configured super admin exists..."
    su -s /bin/sh www-data -c 'php artisan app:create-super-admin --non-interactive'
fi

if [ -n "${SUPER_ADMIN_RECOVERY_EMAIL:-}" ]; then
    echo "Running the requested super admin recovery..."
    if [ "${SUPER_ADMIN_RESET_2FA:-false}" = "true" ]; then
        su -s /bin/sh www-data -c 'php artisan app:recover-super-admin "$SUPER_ADMIN_RECOVERY_EMAIL" --non-interactive --reset-2fa'
    else
        su -s /bin/sh www-data -c 'php artisan app:recover-super-admin "$SUPER_ADMIN_RECOVERY_EMAIL" --non-interactive'
    fi
fi

echo "Refreshing Laravel caches..."
su -s /bin/sh www-data -c 'php artisan config:clear'
su -s /bin/sh www-data -c 'php artisan config:cache'
su -s /bin/sh www-data -c 'php artisan route:cache'
su -s /bin/sh www-data -c 'php artisan view:cache'

echo "Starting Apache..."
exec apache2-foreground
