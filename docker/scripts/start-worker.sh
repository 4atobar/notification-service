#!/usr/bin/env bash
set -e

echo "===> [Worker] Установка зависимостей Composer..."
if [ -f composer.lock ]; then
    composer install --no-interaction --prefer-dist --optimize-autoloader
else
    echo "     composer.lock не найден, запускаем composer update..."
    composer update --no-interaction --prefer-dist --optimize-autoloader
fi

echo "===> [Worker] Ожидание завершения миграций (5 сек)..."
sleep 5

echo "===> [Worker] Запуск обработчика очереди RabbitMQ..."
echo "     Очередь: notifications (x-max-priority=10)"
echo "     Приоритеты: transactional=10, marketing=1"

exec php artisan queue:work rabbitmq \
    --queue=notifications \
    --timeout=120 \
    --sleep=3 \
    --max-jobs=0 \
    --verbose
