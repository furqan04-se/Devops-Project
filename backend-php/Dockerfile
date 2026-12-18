# syntax=docker/dockerfile:1

# ---- Stage 1: install production Composer dependencies ----
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist \
        --no-scripts --no-autoloader --ignore-platform-reqs
COPY src/ src/
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative

# ---- Stage 2: runtime (PHP 8.3 + Apache) ----
FROM php:8.3-apache

ARG APP_VERSION=1.0.0
LABEL org.opencontainers.image.title="airline-backend-php" \
      org.opencontainers.image.version="${APP_VERSION}"

RUN a2enmod rewrite headers \
 && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && printf 'expose_php = Off\n' > "$PHP_INI_DIR/conf.d/zz-app.ini" \
 && mkdir -p /var/www/storage \
 && chown www-data:www-data /var/www/storage

COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf

WORKDIR /var/www/html
COPY --from=vendor /app/vendor/ vendor/
COPY public/ public/
COPY src/ src/
COPY data/ data/

ENV APP_VERSION=${APP_VERSION} \
    DB_DSN=sqlite:/var/www/storage/app.sqlite \
    ML_SERVICE_URL=http://ml-service:5000

VOLUME ["/var/www/storage"]
EXPOSE 80

HEALTHCHECK --interval=10s --timeout=3s --start-period=10s --retries=5 \
  CMD php -r 'exit(@file_get_contents("http://127.0.0.1/health") === false ? 1 : 0);'
