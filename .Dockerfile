FROM php:8.2-fpm

# Eliminar Apache
RUN apt-get update && apt-get remove -y \
    apache2 apache2-bin apache2-utils apache2-data || true

# Dependencias del sistema
RUN apt-get update && apt-get install -y \
    nginx \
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

# Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
COPY . .

# Permisos
RUN chown -R www-data:www-data /var/www/html \
    && chmod -R 775 storage bootstrap/cache

# Dependencias PHP
RUN composer install --no-dev --optimize-autoloader

# Nginx
COPY nginx.conf /etc/nginx/nginx.conf

EXPOSE 9000

# ⬇️ TODO Laravel se ejecuta al iniciar el contenedor
CMD php artisan key:generate --force \
 && php artisan migrate --force \
 && php artisan storage:link || true \
 && php-fpm -D \
 && nginx -g "daemon off;"
