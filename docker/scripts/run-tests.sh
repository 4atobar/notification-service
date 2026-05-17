#!/usr/bin/env bash
set -e

echo "===> [Tests] Установка зависимостей (включая dev)..."
composer install --no-interaction --prefer-dist

echo "===> [Tests] Запуск миграций на тестовой базе данных..."
php artisan migrate --force --no-interaction

echo "===> [Tests] Запуск тест-сьюта..."
exec ./vendor/bin/phpunit \
    --configuration phpunit.xml \
    --colors=always \
    "$@"
