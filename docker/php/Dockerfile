FROM php:8.3-fpm

RUN apt-get update && apt-get install -y \
        libpq-dev \
        libicu-dev \
        libzip-dev \
        libonig-dev \
        unzip \
        git \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_pgsql \
        pgsql \
        intl \
        zip \
        bcmath \
        opcache \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN { \
        echo "date.timezone = Asia/Tashkent"; \
        echo "max_execution_time = 300"; \
        echo "memory_limit = 256M"; \
    } > /usr/local/etc/php/conf.d/app.ini

# The diagnostics page makes many slow, sequential Trello/Drive API calls and can tie up a
# worker for minutes - give the pool enough headroom that webhook/admin requests aren't starved.
RUN { \
        echo "[www]"; \
        echo "pm.max_children = 15"; \
        echo "pm.start_servers = 3"; \
        echo "pm.min_spare_servers = 2"; \
        echo "pm.max_spare_servers = 6"; \
    } > /usr/local/etc/php-fpm.d/zz-pool.conf

WORKDIR /app

CMD ["php-fpm"]
