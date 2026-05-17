# Notification Service

Микросервис для массовой и транзакционной рассылки уведомлений (SMS / Email) с приоритизацией трафика, гарантией доставки и детализацией статусов.

**Стек:** PHP 8.3 · Laravel 12 · PostgreSQL 16 · RabbitMQ 3.13 · Redis 7

---

## Архитектура

```
┌─────────────┐   POST /notifications   ┌──────────────────────┐
│   Клиент    │ ──────────────────────► │  Laravel API         │
└─────────────┘                         │  :8000               │
                                        └──────────┬───────────┘
                                                   │ dispatch job
                              ┌────────────────────┼────────────────────┐
                              │   RabbitMQ         │                    │
                              │  ┌─────────────────▼─────────────────┐  │
                              │  │  notifications (x-max-priority=10)│  │
                              │  │  transactional → priority = 10    │  │
                              │  │  marketing     → priority = 1     │  │
                              │  └────────────┬──────────────────────┘  │
                              └───────────────┼─────────────────────────┘
                                              │ consume
                                   ┌──────────▼──────────┐
                                   │   Queue Worker      │
                                   │  ┌───────────────┐  │
                                   │  │ Redis dedup   │  │  ← exactly-once
                                   │  └───────────────┘  │
                                   │  ┌───────────────┐  │
                                   │  │ SMS / Email   │  │  ← gateway mock
                                   │  │    Gateway    │  │
                                   │  └───────────────┘  │
                                   └──────────┬──────────┘
                                              │ update status
                                   ┌──────────▼──────────┐
                                   │     PostgreSQL      │
                                   │  campaigns          │
                                   │  notifications      │
                                   └─────────────────────┘
```

### Ключевые решения

| Требование | Решение |
|---|---|
| Приоритизация трафика | RabbitMQ `x-max-priority=10`. Одна очередь `notifications` с `x-max-priority=10`. Транзакционные публикуются с `priority=10`, маркетинговые с `priority=1`. Брокер отдаёт воркеру сообщения с бо́льшим приоритетом первыми. |
| Гарантия at-least-once | RabbitMQ durable queues + durable messages; ACK отправляется только после успешной обработки |
| Exactly-once (бизнес-уровень) | Redis `SET NX EX` на идемпотентный ключ уведомления — повторная доставка одного job'а игнорируется |
| Дедупликация запросов | SHA-256 fingerprint кампании (channel + type + message + sorted subscriber_ids) хранится в PostgreSQL |
| Permanent failures | `GatewayPermanentException` → статус `discarded`, job не перевыставляется |
| Персистентность очереди | RabbitMQ durable queues + Redis `appendonly yes` |

---

## Запуск

### Требования
- Docker ≥ 24
- Docker Compose v2

### 1. Запустить весь стек

```bash
docker-compose up --build
```

| Сервис | URL |
|---|---|
| API | http://localhost:8000 |
| PostgreSQL | localhost:5432 (notify / notify) |
| Redis | localhost:6379 |

> Миграции запускаются автоматически при старте контейнера `api`.

### 2. Остановить

```bash
docker-compose down        # остановить контейнеры
docker-compose down -v     # + удалить все volumes (полный сброс данных)
```

---

## Тесты

Тесты запускаются с `QUEUE_CONNECTION=sync` — job'ы выполняются синхронно, что позволяет сразу проверять итоговое состояние БД без ручной обработки очереди.

```bash
# Запустить весь тест-сьют
docker-compose -f docker-compose.yml -f docker-compose.test.yml \
    run --rm test

# Только Unit-тесты
docker-compose -f docker-compose.yml -f docker-compose.test.yml \
    run --rm test --testsuite=Unit

# Только Feature-тесты
docker-compose -f docker-compose.yml -f docker-compose.test.yml \
    run --rm test --testsuite=Feature

# Конкретный класс
docker-compose -f docker-compose.yml -f docker-compose.test.yml \
    run --rm test --filter=DeduplicationTest
```

### Покрытие тестами

| Класс | Что проверяется |
|---|---|
| `NotificationSendTest` | Полный pipeline POST → job → gateway → статус в БД; валидация; permanent & transient failures |
| `DeduplicationTest` | Дедупликация на уровне кампании и воркера; порядок subscriber_ids не влияет на ключ |
| `NotificationStatusTest` | GET /notifications/{id}; GET /subscribers/{id}/notifications с фильтрами и пагинацией |
| `DeduplicationServiceTest` | Unit: Redis NX acquire / release / isDuplicate |
| `GatewayTest` | Unit: SMS/Email gateway mocks; permanent failure triggers |

---

## API

### Postman

Импортировать файл `postman_collection.json`.

---

### `POST /api/v1/notifications` — запустить рассылку

```json
{
  "channel": "sms",
  "type": "transactional",
  "message": "Ваш код: 123456",
  "subscriber_ids": ["user-1", "user-2", "user-3"]
}
```

| Поле | Тип | Значения |
|---|---|---|
| `channel` | string | `sms`, `email` |
| `type` | string | `transactional` (высокий приоритет), `marketing` |
| `message` | string | до 1600 символов |
| `subscriber_ids` | string[] | 1–10 000 |

> Запрос **идемпотентен**: повторный вызов с тем же телом вернёт тот же `campaign_id`.

---

### `GET /api/v1/notifications/{id}` — статус уведомления


Статусы: `queued` → `sent` → `delivered` / `discarded`

---

### `GET /api/v1/subscribers/{subscriberId}/notifications` — история

Query-параметры: `status`, `channel`, `per_page` (1–100), `page`.

---

## Gateway-заглушки

| Заглушка | Permanent failure |
|---|---|
| `SmsGateway` | subscriber_id начинается с `000` или `999` |
| `EmailGateway` | домен `invalid.tld` или `nonexistent.example` |

Случайные transient-сбои настраиваются через `GATEWAY_FAILURE_RATE` (0.0–1.0).

---

## Конфигурация

| Переменная | По умолчанию | Описание |
|---|---|---|
| `DEDUP_TTL` | `86400` | TTL Redis-лока дедупликации (секунды) |
| `GATEWAY_FAILURE_RATE` | `0.0` | Доля случайных transient-ошибок gateway |
| `RABBITMQ_HOST` | `rabbitmq` | Хост брокера сообщений |
| `REDIS_HOST` | `redis` | Хост Redis |
