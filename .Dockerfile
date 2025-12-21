FROM php:8.2-fpm

# Eliminar Apache SI O SI
RUN apt-get update && apt-get remove -y \
    apache2 apache2-bin apache2-utils apache2-data || true

# Dependencias necesarias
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

# Permisos Laravel
RUN chown -R www-data:www-data /var/www/html \
 && chmod -R 775 storage bootstrap/cache

# Dependencias PHP
RUN composer install --no-dev --optimize-autoloader

# Configuración nginx
COPY nginx.conf /etc/nginx/nginx.conf

# Limpieza
RUN php artisan config:clear \
 && php artisan cache:clear \
 && php artisan storage:link || true

EXPOSE 80

CMD ["sh", "-c", "php-fpm -D && nginx -g 'daemon off;'"]
