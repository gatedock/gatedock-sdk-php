FROM php:8.3-cli
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*
RUN if ! php -m | grep -qi '^sodium$'; then docker-php-ext-install sodium; fi
WORKDIR /app
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY . /src
WORKDIR /src/examples/plain-php
RUN composer update --no-interaction --prefer-dist
EXPOSE 8088
CMD ["php", "-S", "0.0.0.0:8088", "-t", "public", "public/index.php"]
