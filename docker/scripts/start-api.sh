#!/usr/bin/env bash
set -e

echo "===> [API] Установка зависимостей Composer..."
# Если composer.lock есть — воспроизводимая установка зафиксированных версий.
# Если нет (первый запуск из чистого репозитория) — генерируем lock-файл.
if [ -f composer.lock ]; then
    composer install --no-interaction --prefer-dist --optimize-autoloader
else
    echo "     composer.lock не найден, запускаем composer update..."
    composer update --no-interaction --prefer-dist --optimize-autoloader
fi

echo "===> [API] Запуск миграций..."
php artisan migrate --force --no-interaction

echo "===> [API] Очистка кешей конфигурации и маршрутов..."
php artisan config:clear
php artisan route:clear
php artisan view:clear

echo "===> [API] Запуск HTTP-сервера на 0.0.0.0:8000..."
exec php artisan serve --host=0.0.0.0 --port=8000
