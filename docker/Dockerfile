# FrankenPHP serves Laravel's public/ directory directly (no separate nginx/fpm).
# HTTPS is terminated by the ingress/tunnel, so the container listens on plain HTTP :8080.
FROM dunglas/frankenphp:1-php8.4 AS base

RUN install-php-extensions pdo_mysql intl zip bcmath gd exif pcntl opcache

# CSV imports (e.g. years of past check-ins) are a few MB: allow uploads up to 25 MB.
RUN printf 'upload_max_filesize = 25M\npost_max_size = 30M\nmemory_limit = 256M\n' > "$PHP_INI_DIR/conf.d/zz-uploads.ini"

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV SERVER_NAME=:8080 \
    COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_HOME=/tmp/composer \
    CADDY_GLOBAL_OPTIONS="auto_https off" \
    XDG_CONFIG_HOME=/tmp/caddy-config \
    XDG_DATA_HOME=/tmp/caddy-data

WORKDIR /app

# ---- dev: source is bind-mounted, nothing baked in ----
FROM base AS dev
RUN install-php-extensions xdebug-stable || true
ENV XDEBUG_MODE=off

# ---- prod: self-contained image ----
FROM base AS prod
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY . .
RUN rm -f .env \
 && composer dump-autoload --optimize --no-dev \
 && php artisan filament:assets \
 && rm -rf /tmp/composer \
 && mkdir -p /tmp/caddy-config /tmp/caddy-data \
 && chown -R www-data:www-data storage bootstrap/cache /tmp/caddy-config /tmp/caddy-data

COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

USER www-data
EXPOSE 8080
HEALTHCHECK --interval=30s --timeout=5s CMD curl -fsS http://127.0.0.1:8080/up || exit 1
ENTRYPOINT ["entrypoint.sh"]
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]

# ---- ha: Home Assistant app (settings from /data/options.json) ----
FROM prod AS ha
# Starts as root only to read /data/options.json and prepare /data; run.sh
# then runs migrations, the scheduler and the web server as www-data.
USER root
COPY docker/ha/options-to-env.php /usr/local/lib/ha/options-to-env.php
COPY docker/ha/run.sh /usr/local/bin/ha-run.sh
RUN chmod +x /usr/local/bin/ha-run.sh
LABEL io.hass.type="addon" \
      io.hass.name="Volunteer Check-In"
ENTRYPOINT ["/usr/local/bin/ha-run.sh"]
CMD []
