<?php

namespace App\Support\Health;

use Illuminate\Redis\RedisManager;
use Illuminate\Support\Facades\Log;
use Throwable;

final class RedisCheck implements HealthCheck
{
    public function __construct(private readonly RedisManager $redis) {}

    public function name(): string
    {
        return 'redis';
    }

    public function passes(): bool
    {
        try {
            $reply = $this->redis->connection()->command('ping');

            // phpredis answers true; other clients answer "PONG" or "+PONG".
            return $reply === true || (is_string($reply) && str_contains(strtoupper($reply), 'PONG'));
        } catch (Throwable $e) {
            Log::warning('Health check failed', ['check' => $this->name(), 'exception' => $e::class, 'message' => $e->getMessage()]);

            return false;
        }
    }
}
