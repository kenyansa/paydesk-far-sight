#!/bin/sh
# Container entrypoint for the single-container deployment (docker/render).
# Prepares Laravel against the hosted database, then hands over to supervisord.
set -eu

cd /var/www/html

# Render gives every service its public URL; use it unless set explicitly.
# The M-Pesa callback is then {URL}/api/v1/mpesa/callback/{MPESA_CALLBACK_SECRET}.
if [ -n "${RENDER_EXTERNAL_URL:-}" ]; then
    export APP_URL="${APP_URL:-$RENDER_EXTERNAL_URL}"
    export FRONTEND_URL="${FRONTEND_URL:-$RENDER_EXTERNAL_URL}"
    export MPESA_CALLBACK_BASE_URL="${MPESA_CALLBACK_BASE_URL:-$RENDER_EXTERNAL_URL}"
fi

# nginx listens on the port the host chose.
envsubst '${PORT}' < /etc/nginx/paydesk.conf.template > /etc/nginx/http.d/default.conf
mkdir -p /run/nginx

# Bake the environment into Laravel's caches (php-fpm workers don't see env vars).
php artisan config:cache
php artisan route:cache
php artisan view:cache

php artisan migrate --force

# First boot on an empty database: load the demo accounts and data.
if [ "$(php artisan tinker --execute='echo App\Models\User::count();' | tail -n 1)" = "0" ]; then
    echo "Empty database: seeding demo data."
    php artisan db:seed --force
fi

# The free tier's disk is temporary: put back placeholders for lost KYC PDFs.
php artisan kyc:restore-missing-files

# Commands above ran as root; the app runs as www-data.
chown -R www-data:www-data storage bootstrap/cache

exec supervisord -c /etc/supervisord.conf
