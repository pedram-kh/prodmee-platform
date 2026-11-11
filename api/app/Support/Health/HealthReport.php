<?php

namespace App\Support\Health;

/**
 * Runs every health check and summarises the result as ok/failing only.
 */
final class HealthReport
{
    public const OK = 'ok';

    public const FAILING = 'failing';

    /** @var list<HealthCheck> */
    private readonly array $checks;

    public function __construct(DatabaseCheck $database, RedisCheck $redis, StorageCheck $storage)
    {
        $this->checks = [$database, $redis, $storage];
    }

    /**
     * @return array{status: 'ok'|'failing', checks: array<string, 'ok'|'failing'>}
     */
    public function run(): array
    {
        $results = [];

        foreach ($this->checks as $check) {
            $results[$check->name()] = $check->passes() ? self::OK : self::FAILING;
        }

        return [
            'status' => in_array(self::FAILING, $results, true) ? self::FAILING : self::OK,
            'checks' => $results,
        ];
    }
}
