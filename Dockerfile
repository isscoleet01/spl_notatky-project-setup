# Базовий образ для всіх мікросервісів платформи "Електронні щоденники".
FROM php:8.2-cli

# Розширення PHP: робота з SQLite та архівами (для Composer).
RUN apt-get update \
    && apt-get install -y --no-install-recommends libzip-dev libsqlite3-dev unzip git \
    && docker-php-ext-install pdo pdo_sqlite zip \
    && rm -rf /var/lib/apt/lists/*

# Встановлення Composer.
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts

COPY . .

# Каталоги для даних, кешу, логів і завантажень.
RUN mkdir -p var/logs var/cache var/ratelimit var/uploads \
    services/auth/data services/notes/data \
    && chmod -R 777 var services/auth/data services/notes/data

# Порт перевизначається у docker-compose для кожного сервісу.
EXPOSE 8080 8081 8082
