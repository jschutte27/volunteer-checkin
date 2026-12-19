#!/bin/sh
# Home Assistant app entrypoint.
set -e

# Settings from the app's Configuration tab -> environment variables.
OPTIONS_ENV="$(php /usr/local/lib/ha/options-to-env.php)"
eval "$OPTIONS_ENV"
unset OPTIONS_ENV

cd /app
php artisan config:cache >/dev/null
php artisan route:cache >/dev/null
php artisan view:cache >/dev/null
php artisan migrate --force

# Scheduler (auto check-out) in the background, restarted if it ever exits.
(
  while true; do
    php artisan schedule:work || true
    echo "[volunteer-checkin] scheduler stopped, restarting in 10s" >&2
    sleep 10
  done
) &

echo "[volunteer-checkin] Starting web server on port 8080 (public URL: ${APP_URL})" >&2
exec frankenphp run --config /etc/caddy/Caddyfile
