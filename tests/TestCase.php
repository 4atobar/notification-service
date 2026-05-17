<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Redis;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Очищаем Redis-ключи дедупликации между тестами.
        // В тестах используется DB=2 (phpunit.xml), чтобы не затронуть production-данные.
        Redis::flushdb();
    }
}
