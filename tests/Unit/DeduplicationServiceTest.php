<?php

namespace Tests\Unit;

use App\Services\DeduplicationService;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class DeduplicationServiceTest extends TestCase
{
    private DeduplicationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new DeduplicationService(ttl: 60);
    }

    public function test_first_acquire_returns_true(): void
    {
        $this->assertTrue($this->service->acquire('unique-key-1'));
    }

    public function test_second_acquire_with_same_key_returns_false(): void
    {
        $this->service->acquire('unique-key-2');
        $this->assertFalse($this->service->acquire('unique-key-2'));
    }

    public function test_different_keys_are_independent(): void
    {
        $this->assertTrue($this->service->acquire('key-a'));
        $this->assertTrue($this->service->acquire('key-b'));
    }

    public function test_is_duplicate_returns_false_for_unknown_key(): void
    {
        $this->assertFalse($this->service->isDuplicate('brand-new-key'));
    }

    public function test_is_duplicate_returns_true_after_acquire(): void
    {
        $this->service->acquire('acquired-key');
        $this->assertTrue($this->service->isDuplicate('acquired-key'));
    }

    public function test_release_allows_reacquire(): void
    {
        $this->service->acquire('releasable-key');
        $this->service->release('releasable-key');
        $this->assertTrue($this->service->acquire('releasable-key'));
    }
}
