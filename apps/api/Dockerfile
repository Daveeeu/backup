FROM composer:2 AS vendor

WORKDIR /app

COPY apps/api/composer.json apps/api/composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --no-progress \
    --prefer-dist \
    --optimize-autoloader \
    --no-scripts

COPY apps/api ./
RUN composer dump-autoload --classmap-authoritative --no-dev \
    && php artisan package:discover --ansi

FROM php:8.4-fpm-alpine

RUN apk add --no-cache \
        curl \
        icu-dev \
        libzip-dev \
        nginx \
        oniguruma-dev \
        postgresql-dev \
        supervisor \
        unzip \
        zip \
        $PHPIZE_DEPS \
    && docker-php-ext-install bcmath intl opcache pcntl pdo_pgsql zip \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del $PHPIZE_DEPS \
    && mkdir -p /run/nginx /var/log/supervisor

WORKDIR /var/www/html

COPY apps/api/docker/nginx.conf /etc/nginx/http.d/default.conf
COPY apps/api/docker/php-fpm.conf /usr/local/etc/php-fpm.d/zz-app.conf
COPY apps/api/docker/supervisord.conf /etc/supervisord.conf
COPY apps/api/docker/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY --from=vendor /app /var/www/html

RUN mkdir -p \
        /var/www/html/storage/framework/cache/data \
        /var/www/html/storage/framework/sessions \
        /var/www/html/storage/framework/views \
        /var/www/html/bootstrap/cache \
    && chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache /run/nginx

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
  CMD curl --fail --silent http://127.0.0.1/api/v1/health/live >/dev/null || exit 1

CMD ["supervisord", "-c", "/etc/supervisord.conf"]
