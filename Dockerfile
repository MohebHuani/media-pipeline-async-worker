FROM php:8.3-fpm-alpine@sha256:1180fcd9c96923142c08b3bb6b7fac865dbf3c802fc9f42982e5323aedee97a8
RUN apk upgrade --no-cache && apk add --no-cache 'libxml2>=2.13.9-r5'
RUN apk add --no-cache git unzip libzip-dev icu-dev oniguruma-dev $PHPIZE_DEPS  libwebp-dev libjpeg-turbo-dev libpng-dev
RUN docker-php-ext-install pdo_mysql intl bcmath pcntl zip && pecl install redis && docker-php-ext-enable redis
RUN docker-php-ext-configure gd --with-webp --with-jpeg && docker-php-ext-install gd exif
COPY --from=composer:2@sha256:5b2137f112f939a92788ceb5e55f54859d9dbf467a44037cf7760bdda949f365 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY . .
RUN mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/app/private storage/logs
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader && chown -R www-data:www-data storage bootstrap/cache
USER www-data
