<?php

namespace App\Console\Commands;

use App\Domain\Identity\Models\User;
use GuzzleHttp\TransferStats;
use Illuminate\Console\Command;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\NewAccessToken;

/**
 * Staging S-03: two measurements on staging, from inside a one-off task (a token is minted and used
 * there, never printed; deleted at the end). Staging only.
 *
 * - `tokens` (TD-016): Postgres's own update counter for `personal_access_tokens` before and after N
 *   authenticated calls through the staging address: how many `last_used_at` writes N requests cause.
 * - `streams` (TD-037): K Sícala replies at once (short), then one long reply, through the staging
 *   address; each one's time to first byte and total time, and whether it ended cleanly (`message.end`,
 *   no `error`); and what the calls cost (the usage table's micros).
 *
 * Prints numbers only: never a token, a reply's text or a key.
 */
final class StagingMeasureCommand extends Command
{
    protected $signature = 'staging:measure
        {what : tokens or streams}
        {--origin= : The staging address, https://…}
        {--email=olivia@example.test : A seed account}
        {--requests=50 : tokens: how many authenticated calls}
        {--concurrent=6 : streams: how many short replies at once}
        {--settle=15 : tokens: seconds to wait for Postgres to report its counters}
        {--long-words=1500 : streams: the length of the long reply in words (about 1,500 runs 30 s or more)}';

    protected $description = 'Staging only: measure last_used_at writes (TD-016) or Sícala streams (TD-037)';

    public function handle(): int
    {
        if (! $this->laravel->environment('staging')) {
            $this->error('staging:measure runs only when APP_ENV=staging.');

            return self::FAILURE;
        }
        $origin = rtrim((string) $this->option('origin'), '/');
        if (preg_match('#^https://[a-z0-9.-]+$#', $origin) !== 1) {
            $this->error('--origin must be the staging address, https://…');

            return self::FAILURE;
        }
        $user = User::query()->where('email', (string) $this->option('email'))->first();
        if ($user === null) {
            $this->error('No seed account '.(string) $this->option('email').'.');

            return self::FAILURE;
        }
        $token = $user->createToken('staging-measure', ['*'], now()->addMinutes(30));
        try {
            return match ((string) $this->argument('what')) {
                'tokens' => $this->tokens($origin, $token),
                'streams' => $this->streams($origin, $token),
                default => $this->unknown(),
            };
        } finally {
            $token->accessToken->delete();
        }
    }

    private function unknown(): int
    {
        $this->error('what must be tokens or streams.');

        return self::FAILURE;
    }

    private function tokens(string $origin, NewAccessToken $token): int
    {
        $n = max(1, (int) $this->option('requests'));
        $before = $this->tokenUpdates();
        $started = microtime(true);
        $ok = 0;
        for ($i = 0; $i < $n; $i++) {
            $status = Http::timeout(20)->withToken($token->plainTextToken)->acceptJson()->get($origin.'/api/v1/me')->status();
            $ok += $status === 200 ? 1 : 0;
        }
        $seconds = microtime(true) - $started;
        // Backends report their table counters within about ten seconds of going idle.
        sleep(max(0, (int) $this->option('settle')));
        $after = $this->tokenUpdates();
        $updates = $after - $before;
        $this->line(sprintf('tokens: %d calls to /api/v1/me in %.1f s (%.1f a second), %d answered 200', $n, $seconds, $n / max($seconds, 0.001), $ok));
        $this->line(sprintf('tokens: personal_access_tokens updates (n_tup_upd) %d -> %d: %d writes, %.2f a call', $before, $after, $updates, $updates / $n));

        return $ok === $n ? self::SUCCESS : self::FAILURE;
    }

    private function tokenUpdates(): int
    {
        $row = DB::selectOne("select n_tup_upd from pg_stat_user_tables where relname = 'personal_access_tokens'");

        return is_object($row) && property_exists($row, 'n_tup_upd') && is_numeric($row->n_tup_upd) ? (int) $row->n_tup_upd : 0;
    }

    private function streams(string $origin, NewAccessToken $token): int
    {
        $k = max(1, min(8, (int) $this->option('concurrent')));
        $base = $origin.'/api/v1/me/sicala/conversations';
        $client = fn () => Http::timeout(300)->withToken($token->plainTextToken)->acceptJson();

        $ids = [];
        for ($i = 0; $i <= $k; $i++) {
            $id = $client()->post($base, [])->json('data.id');
            if (! is_string($id)) {
                $this->error('Could not open a conversation.');

                return self::FAILURE;
            }
            $ids[] = $id;
        }
        $long = array_pop($ids);

        $stats = [];
        $started = microtime(true);
        $responses = Http::pool(function (Pool $pool) use ($ids, $base, $token, &$stats): array {
            $requests = [];
            foreach ($ids as $i => $id) {
                $requests[] = $pool->as("s{$i}")->timeout(300)->withToken($token->plainTextToken)->acceptJson()
                    ->withOptions(['on_stats' => function (TransferStats $s) use (&$stats, $i): void {
                        $stats["s{$i}"] = self::timing($s);
                    }])
                    ->post("{$base}/{$id}/messages", ['text' => 'Reply with one short sentence: what is a logline?']);
            }

            return $requests;
        });
        $wall = microtime(true) - $started;
        $clean = 0;
        foreach ($responses as $name => $response) {
            $ended = $response instanceof Response && $this->endedCleanly($response);
            $clean += $ended ? 1 : 0;
            $this->line(sprintf('streams: %s at once: status %s, first byte %.1f s, total %.1f s, %s', $name, $response instanceof Response ? $response->status() : 'none',
                $stats[$name]['ttfb'] ?? 0, $stats[$name]['total'] ?? 0, $ended ? 'ended cleanly' : 'NOT ended cleanly'));
        }
        $this->line(sprintf('streams: %d at once in %.1f s of wall time, %d ended cleanly', count($ids), $wall, $clean));

        $longStats = [];
        $response = $client()->withOptions(['on_stats' => function (TransferStats $s) use (&$longStats): void {
            $longStats = self::timing($s);
        }])->post("{$base}/{$long}/messages", ['text' => 'Write a plain-text story of about '.max(100, (int) $this->option('long-words')).' words about a lighthouse keeper. No headings.']);
        $longEnded = $this->endedCleanly($response);
        $this->line(sprintf('streams: long reply: status %d, first byte %.1f s, total %.1f s, %d bytes, %s', $response->status(), $longStats['ttfb'] ?? 0, $longStats['total'] ?? 0,
            strlen($response->body()), $longEnded ? 'ended cleanly' : 'NOT ended cleanly'));

        $all = [...$ids, $long];
        $usage = DB::table('user_usage_events')->whereIn('conversation_id', $all)->selectRaw('count(*) as calls, coalesce(sum(input_tokens),0) as input, coalesce(sum(output_tokens),0) as output, coalesce(sum(cost_micros),0) as micros')->first();
        $n = fn (string $field): int => is_object($usage) && is_numeric($usage->{$field} ?? null) ? (int) $usage->{$field} : 0;
        $this->line(sprintf('streams: cost: %d provider calls, %d input and %d output tokens, %.4f USD', $n('calls'), $n('input'), $n('output'), $n('micros') / 1_000_000));

        return $clean === count($ids) && $longEnded ? self::SUCCESS : self::FAILURE;
    }

    /** @return array{ttfb: float, total: float} */
    private static function timing(TransferStats $stats): array
    {
        $first = $stats->getHandlerStats()['starttransfer_time'] ?? 0;

        return ['ttfb' => is_numeric($first) ? (float) $first : 0.0, 'total' => (float) ($stats->getTransferTime() ?? 0)];
    }

    private function endedCleanly(Response $response): bool
    {
        $body = $response->body();

        return $response->status() === 200 && str_contains($body, 'event: message.end') && ! str_contains($body, 'event: error');
    }
}
