FROM node:24-bookworm AS node
FROM composer:2 AS composer
FROM php:8.5-cli-bookworm

ENV LANG=C.UTF-8 LC_ALL=C.UTF-8

RUN apt-get update && apt-get install -y --no-install-recommends git unzip libpq-dev libzip-dev libonig-dev libicu-dev libxml2-dev libcurl4-openssl-dev ca-certificates curl \
    && docker-php-ext-install pdo_pgsql zip intl bcmath pcntl \
    && rm -rf /var/lib/apt/lists/*
COPY install-pg18-client.sh /tmp/install-pg18-client.sh
RUN bash /tmp/install-pg18-client.sh && rm -f /tmp/install-pg18-client.sh && rm -rf /var/lib/apt/lists/*
RUN git config --system --add safe.directory /workspaces/muzik-os
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
RUN php -r 'foreach (["pdo_pgsql", "mbstring", "zip", "intl", "bcmath", "pcntl", "dom", "xml", "xmlwriter", "curl"] as $extension) { if (!extension_loaded($extension)) { fwrite(STDERR, "Missing PHP extension: $extension\n"); exit(1); } }'
