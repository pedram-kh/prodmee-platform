<?php

namespace App\Domain\Platform\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;

/**
 * Counts scheduler runs per minute in Redis (P1-05, C5). Scheduled every minute with onOneServer,
 * like every other task: two scheduler containers must count 1 per minute, never 2. --show prints
 * the counts of the last minutes (smoke-image.sh check 5c; and a liveness check for operators).
 */
final class SchedulerHeartbeatCommand extends Command
{
    private const KEY = 'scheduler:heartbeat:';

    protected $signature = 'scheduler:heartbeat {--show= : Print the counts of the last N minutes instead}';

    protected $description = 'Record one scheduler heartbeat for this minute (or show recent ones)';

    public function handle(): int
    {
        $show = $this->option('show');
        if (is_string($show) && $show !== '') {
            $counts = [];
            for ($i = (int) $show - 1; $i >= 0; $i--) {
                $minute = now()->subMinutes($i)->format('YmdHi');
                $value = Redis::connection()->get(self::KEY.$minute);
                $counts[$minute] = is_numeric($value) ? (int) $value : 0;
            }
            $this->line((string) json_encode($counts));

            return self::SUCCESS;
        }

        $key = self::KEY.now()->format('YmdHi');
        Redis::connection()->incr($key);
        Redis::connection()->expire($key, 86400);

        return self::SUCCESS;
    }
}
