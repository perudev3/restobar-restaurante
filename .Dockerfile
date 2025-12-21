FROM php:8.2-fpm

RUN apt-get update && apt-get install -y \
    nginx \
    gettext-base \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    libzip-dev \
    zip \
    unzip \
    curl \
    git \
    default-mysql-client \
    && docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath gd zip

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
COPY . .

RUN chown -R www-data:www-data /var/www/html \
 && chmod -R 775 storage bootstrap/cache

RUN composer install --no-dev --optimize-autoloader

COPY nginx.conf.template /etc/nginx/templates/nginx.conf.template

RUN php artisan config:clear \
 && php artisan cache:clear \
 && php artisan storage:link || true

CMD envsubst '$PORT' < /etc/nginx/templates/nginx.conf.template > /etc/nginx/nginx.conf \
    && php-fpm -D \
    && nginx -g "daemon off;"
