<?php

namespace App\Support\Health;

use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\Log;
use Throwable;

final class DatabaseCheck implements HealthCheck
{
    public function __construct(private readonly DatabaseManager $db) {}

    public function name(): string
    {
        return 'database';
    }

    public function passes(): bool
    {
        try {
            $value = $this->db->connection()->scalar('select 1');

            return $value === 1 || $value === '1';
        } catch (Throwable $e) {
            Log::warning('Health check failed', ['check' => $this->name(), 'exception' => $e::class, 'message' => $e->getMessage()]);

            return false;
        }
    }
}
