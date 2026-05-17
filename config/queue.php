<?php

return [
    'default' => env('QUEUE_CONNECTION', 'rabbitmq'),

    'connections' => [

        'sync' => [
            'driver' => 'sync',
        ],

        'database' => [
            'driver'       => 'database',
            'connection'   => null,
            'table'        => 'jobs',
            'queue'        => 'default',
            'retry_after'  => 90,
            'after_commit' => false,
        ],

        'rabbitmq' => [
            'driver' => 'rabbitmq',

            // Одна очередь с поддержкой приоритетов (x-max-priority=10).
            // Транзакционные сообщения публикуются с priority=10,
            // маркетинговые — с priority=1.
            'queue'  => env('RABBITMQ_QUEUE', 'notifications'),

            'connection' => PhpAmqpLib\Connection\AMQPLazyConnection::class,

            'hosts' => [
                [
                    'host'     => env('RABBITMQ_HOST', 'rabbitmq'),
                    'port'     => env('RABBITMQ_PORT', 5672),
                    'user'     => env('RABBITMQ_LOGIN', 'guest'),
                    'password' => env('RABBITMQ_PASSWORD', 'guest'),
                    'vhost'    => env('RABBITMQ_VHOST', '/'),
                ],
            ],

            'options' => [
                'ssl_options' => [
                    'cafile'      => env('RABBITMQ_SSL_CAFILE', null),
                    'local_cert'  => env('RABBITMQ_SSL_LOCALCERT', null),
                    'local_key'   => env('RABBITMQ_SSL_LOCALKEY', null),
                    'verify_peer' => env('RABBITMQ_SSL_VERIFY_PEER', true),
                    'passphrase'  => env('RABBITMQ_SSL_PASSPHRASE', null),
                ],

                'queue' => [
                    'exchange'             => env('RABBITMQ_EXCHANGE_NAME', 'notifications'),
                    'exchange_type'        => env('RABBITMQ_EXCHANGE_TYPE', 'direct'),
                    'exchange_routing_key' => null,

                    // Включаем поддержку приоритетов внутри очереди.
                    // Значение должно совпадать с x-max-priority в definitions.json.
                    'queue_max_priority'   => 10,

                    'prioritize_delayed' => false,
                    'reroute_failed'     => false,
                    'failed_exchange'    => null,
                    'failed_routing_key' => null,
                ],

                'lazy'               => env('RABBITMQ_LAZY', true),
                'connection_timeout' => 5.0,
                'read_write_timeout' => 8.0,
                'keep_alive'         => false,
                'heartbeat'          => 30,
            ],

            'worker' => env('RABBITMQ_WORKER', 'default'),
        ],

    ],

    'failed' => [
        'driver'   => env('QUEUE_FAILED_DRIVER', 'database-uuids'),
        'database' => env('DB_CONNECTION', 'pgsql'),
        'table'    => 'failed_jobs',
    ],
];
