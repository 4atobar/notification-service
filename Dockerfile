FROM alpine:3.20 AS base

# ── PHP 8.3 и все необходимые расширения через apk ───────────────────────────
RUN apk add --no-cache \
        # runtime-утилиты
        bash \
        curl \
        git \
        unzip \
        # PHP FPM и CLI
        php83 \
        php83-fpm \
        php83-cli \
        # расширения, нужные Laravel
        php83-pdo \
        php83-pdo_pgsql \
        php83-pgsql \
        php83-mbstring \
        php83-zip \
        php83-bcmath \
        php83-intl \
        php83-pcntl \
        php83-tokenizer \
        php83-xml \
        php83-xmlwriter \
        php83-simplexml \
        php83-ctype \
        php83-fileinfo \
        php83-openssl \
        php83-session \
        php83-opcache \
	    php83-phar \
	    php83-dom \
	    php83-curl \
        php83-pecl-redis \
        php83-pecl-amqp \
    # php83 по умолчанию не создаёт симлинк php → php83
    && ln -sf /usr/bin/php83 /usr/bin/php \
    && rm -rf /var/cache/apk/*

# ── Composer ─────────────────────────────────────────────────────────────────
COPY --from=composer:2.7 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# ── PHP конфигурация ─────────────────────────────────────────────────────────
COPY docker/php/php.ini /etc/php83/conf.d/app.ini

# ── Зависимости (только prod) ────────────────────────────────────────────────
# Если composer.lock есть — воспроизводимая установка зафиксированных версий.
# Если нет (первый запуск из чистого репозитория) — генерируем lock-файл.
COPY composer.json composer.lock* ./
RUN if [ -f composer.lock ]; then \
        composer install \
            --no-interaction \
            --no-plugins \
            --no-scripts \
            --prefer-dist \
            --optimize-autoloader \
            --no-dev; \
    else \
        composer update \
            --no-interaction \
            --no-plugins \
            --no-scripts \
            --prefer-dist \
            --optimize-autoloader \
            --no-dev; \
    fi

COPY . .

RUN chown -R nobody:nobody storage bootstrap/cache \
    && chmod -R 755 storage bootstrap/cache

# ── Dev / Test стейдж (включает devDependencies) ─────────────────────────────
FROM base AS dev

RUN if [ -f composer.lock ]; then \
        composer install --no-interaction --no-plugins --no-scripts --prefer-dist; \
    else \
        composer update --no-interaction --no-plugins --no-scripts --prefer-dist; \
    fi

EXPOSE 8000

CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]

# ── Worker стейдж ─────────────────────────────────────────────────────────────
FROM base AS worker

# Одна очередь "notifications" с поддержкой приоритетов (x-max-priority=10).
# Транзакционные сообщения публикуются с priority=10, маркетинговые — с priority=1.
# RabbitMQ сам отдаёт воркеру сообщения с наибольшим приоритетом первыми.
#
CMD ["php", "artisan", "queue:work", \
     "--queue=notifications", \
     "--timeout=120", \
     "--sleep=3", \
     "--max-jobs=0"]
