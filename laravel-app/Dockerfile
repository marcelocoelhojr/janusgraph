FROM php:8.3-fpm-alpine

# Dependências básicas
RUN apk add --no-cache bash libstdc++ icu-dev libzip-dev oniguruma-dev git curl unzip \
  && docker-php-ext-install intl opcache

# Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Instalar dependências sem dev (já existem no host, mas garantimos a build limpa)
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-progress || true

# Copiar código
COPY . .

# Otimizações básicas
RUN php artisan key:generate || true \
  && php artisan optimize || true

EXPOSE 9000
CMD ["php-fpm", "-F"]
