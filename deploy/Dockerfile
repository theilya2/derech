# Production image for the Derech backend (Laravel + Filament + Reverb).
# One image runs every role: web (nginx + php-fpm), reverb, scheduler, queue.
ARG BASE_IMAGE=serversideup/php:8.4-fpm-nginx@sha256:dfc46c95484ee0490ba2b920368524d98312c62d5cff3db73d5fdb10161e15af
FROM ${BASE_IMAGE}

ARG PHP_EXTENSIONS="intl bcmath"
USER root
RUN if [ -n "$PHP_EXTENSIONS" ]; then install-php-extensions $PHP_EXTENSIONS; fi
USER www-data

ENV PHP_OPCACHE_ENABLE=1 \
    AUTORUN_ENABLED=false \
    SSL_MODE=off

WORKDIR /var/www/html

# Dependencies first, so code changes don't reinstall them.
COPY --chown=www-data:www-data backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader --prefer-dist

COPY --chown=www-data:www-data backend/ ./
RUN composer dump-autoload --optimize --no-dev \
 && php artisan package:discover --ansi \
 && php artisan filament:assets \
 && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs
