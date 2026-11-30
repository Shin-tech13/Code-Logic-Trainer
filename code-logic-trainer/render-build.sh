#!/usr/bin/env bash
# exit on error
set -o errexit

# Install composer dependencies
composer install --no-dev --optimize-autoloader

# Run database migrations and seeders safely on production
php artisan migrate --force

if [ -n "${SUPER_ADMIN_EMAIL:-}" ] && [ -n "${SUPER_ADMIN_PASSWORD:-}" ]; then
    echo "Ensuring the configured super admin exists..."
    php artisan app:create-super-admin --non-interactive
fi

if [ -n "${SUPER_ADMIN_RECOVERY_EMAIL:-}" ]; then
    echo "Running the requested super admin recovery..."
    if [ "${SUPER_ADMIN_RESET_2FA:-false}" = "true" ]; then
        php artisan app:recover-super-admin "$SUPER_ADMIN_RECOVERY_EMAIL" --non-interactive --reset-2fa
    else
        php artisan app:recover-super-admin "$SUPER_ADMIN_RECOVERY_EMAIL" --non-interactive
    fi
fi

php artisan db:seed --class=CodeChallengeSeeder --force

# Cache routes and configuration for fast loading
php artisan config:cache
php artisan route:cache
php artisan view:cache
