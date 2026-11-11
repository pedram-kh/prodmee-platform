<?php

namespace App\Support\Health;

/**
 * Runs every health check and summarises the result as ok/failing only.
 *
 * `checks` is built with its three keys written out (not in a loop) so Scramble can document
 * the exact response schema (P0-02, inventory I2).
 */
final class HealthReport
{
    public const OK = 'ok';

    public const FAILING = 'failing';

    public function __construct(
        private readonly DatabaseCheck $database,
        private readonly RedisCheck $redis,
        private readonly StorageCheck $storage,
    ) {}

    /**
     * @return array{status: 'ok'|'failing', checks: array{database: 'ok'|'failing', redis: 'ok'|'failing', storage: 'ok'|'failing'}}
     */
    public function run(): array
    {
        $checks = [
            'database' => $this->status($this->database),
            'redis' => $this->status($this->redis),
            'storage' => $this->status($this->storage),
        ];

        return [
            'status' => in_array(self::FAILING, $checks, true) ? self::FAILING : self::OK,
            'checks' => $checks,
        ];
    }

    /**
     * @return 'ok'|'failing'
     */
    private function status(HealthCheck $check): string
    {
        return $check->passes() ? self::OK : self::FAILING;
    }
}
