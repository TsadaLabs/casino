FROM php:8.4-fpm-alpine

RUN apk add --no-cache \
    bash \
    git \
    curl \
    unzip \
  supervisor \
    libpq-dev \
    icu-dev \
    oniguruma-dev \
    zlib-dev \
    postgresql-client \
    linux-headers \
  && docker-php-ext-install pdo pdo_pgsql intl mbstring opcache pcntl

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY docker/api/supervisord-worker.conf /etc/supervisord-worker.conf

CMD ["php-fpm", "-F"]
