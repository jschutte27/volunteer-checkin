#!/bin/sh
# Home Assistant app entrypoint.
#
# Starts as root only to read the Supervisor's /data/options.json, keep the
# app key and prepare /data. Everything else (migrations, scheduler, web
# server) runs as the unprivileged www-data user.
set -e

APP_USER=www-data

# Settings from the app's Configuration tab -> environment variables.
OPTIONS_ENV="$(php /usr/local/lib/ha/options-to-env.php)"
eval "$OPTIONS_ENV"
unset OPTIONS_ENV

# The app needs to write its SQLite database (and its -wal/-journal files) in
# /data. Hand over the directory and the database files, including ones
# created as root by versions before 0.3.1. options.json and app_key stay root's.
chown "$APP_USER:$APP_USER" /data
for f in /data/checkin.sqlite /data/checkin.sqlite-*; do
  if [ -e "$f" ]; then chown "$APP_USER:$APP_USER" "$f"; fi
done

as_app() {
  setpriv --reuid="$APP_USER" --regid="$APP_USER" --init-groups --no-new-privs -- "$@"
}

cd /app
as_app php artisan config:cache >/dev/null
as_app php artisan route:cache >/dev/null
as_app php artisan view:cache >/dev/null
as_app php artisan migrate --force

# Scheduler (auto check-out) in the background, restarted if it ever exits.
# (setpriv called directly, not via as_app, so no root subshell stays behind.)
setpriv --reuid="$APP_USER" --regid="$APP_USER" --init-groups --no-new-privs -- sh -c '
  while true; do
    php artisan schedule:work || true
    echo "[volunteer-checkin] scheduler stopped, restarting in 10s" >&2
    sleep 10
  done
' &

# Queue worker for background jobs (CSV imports), restarted if it ever exits.
setpriv --reuid="$APP_USER" --regid="$APP_USER" --init-groups --no-new-privs -- sh -c '
  while true; do
    php artisan queue:work --tries=3 --timeout=300 --max-time=3600 --sleep=3 || true
    sleep 5
  done
' &

echo "[volunteer-checkin] Starting web server on port 8080 as ${APP_USER} (public URL: ${APP_URL})" >&2
exec setpriv --reuid="$APP_USER" --regid="$APP_USER" --init-groups --no-new-privs -- \
  frankenphp run --config /etc/caddy/Caddyfile
