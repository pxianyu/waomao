FROM composer:2 AS composer
FROM php:8.3-cli-bookworm
RUN apt-get update && apt-get install -y --no-install-recommends unzip libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev libxml2-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install bcmath gd pcntl pdo_mysql zip \
    && pecl install redis-6.2.0 xlswriter-1.5.8 \
    && docker-php-ext-enable redis xlswriter \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
WORKDIR /app/backend
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-interaction --no-scripts --no-autoloader --prefer-dist
COPY backend/app ./app
COPY backend/config ./config
COPY backend/plugin ./plugin
COPY backend/support ./support
COPY backend/resource ./resource
COPY backend/start.php backend/webman ./
COPY backend/tests/bootstrap.php ./tests/
COPY backend/tests/Support/HttpTestCase.php backend/tests/Support/TestCase.php backend/tests/Support/TestEnvironment.php ./tests/Support/
COPY backend/tests/Harness ./tests/Harness
COPY backend/tests/Harness/QueueProbeConsumer.php ./app/queue/redis/QueueProbeConsumer.php
COPY backend/tests/Http/TenantIsolationHttpTest.php ./tests/Http/
COPY backend/tests/Integration/WarehouseStockConcurrencyTest.php backend/tests/Integration/ReportExportTaskConcurrencyTest.php ./tests/Integration/
COPY harness/src /app/harness/src
COPY harness/env/probe.php /harness/probe.php
RUN mkdir -p public runtime/exports && composer dump-autoload --no-interaction --no-scripts
