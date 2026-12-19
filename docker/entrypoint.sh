#!/bin/sh
set -e

# Cache config/routes/views at start so env vars from the runtime are used.
php artisan config:cache
php artisan route:cache
php artisan view:cache

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
  php artisan migrate --force
fi

exec "$@"
