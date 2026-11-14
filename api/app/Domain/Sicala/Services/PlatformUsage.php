<?php

namespace App\Domain\Sicala\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Sícala usage across the platform, for the admin console (P1-07, D4, TD-038; tenancy.md X7d,
 * X7e). Per company and model for one month: calls, tokens and cost. It never reads `user_id` or
 * `conversation_id` (about a company, never into it, D3). Platform-key spend and a company's own key
 * are told apart, since only the first is Prodmee's cost.
 */
final class PlatformUsage
{
    /**
     * @return array{month: string, totals: array{calls: int, inputTokens: int, outputTokens: int, cacheReadTokens: int, cacheWriteTokens: int, costMicros: int, platformCostMicros: int}, rows: list<array{companyId: string, model: string, calls: int, inputTokens: int, outputTokens: int, cacheReadTokens: int, cacheWriteTokens: int, costMicros: int, platformCostMicros: int}>}
     */
    public function month(Carbon $month, ?string $companyId = null): array
    {
        $start = $month->copy()->utc()->startOfMonth();
        $end = $start->copy()->addMonth();
        $rows = DB::table('company_usage_events')
            ->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->when($companyId !== null, fn ($q) => $q->where('company_id', $companyId))
            ->groupBy('company_id', 'model')
            ->orderByRaw('sum(cost_micros) desc')
            ->get([
                'company_id', 'model',
                DB::raw('count(*) as calls'),
                DB::raw('sum(input_tokens) as input_tokens'),
                DB::raw('sum(output_tokens) as output_tokens'),
                DB::raw('sum(cache_read_tokens) as cache_read_tokens'),
                DB::raw('sum(cache_write_5m_tokens + cache_write_1h_tokens) as cache_write_tokens'),
                DB::raw('sum(cost_micros) as cost_micros'),
                DB::raw("sum(case when key_source = 'platform' then cost_micros else 0 end) as platform_cost_micros"),
            ]);

        $int = fn (object $r, string $k): int => is_numeric($r->{$k} ?? null) ? (int) $r->{$k} : 0;
        $str = fn (object $r, string $k): string => is_string($r->{$k} ?? null) ? $r->{$k} : '';
        $out = [];
        $totals = ['calls' => 0, 'inputTokens' => 0, 'outputTokens' => 0, 'cacheReadTokens' => 0, 'cacheWriteTokens' => 0, 'costMicros' => 0, 'platformCostMicros' => 0];
        foreach ($rows as $r) {
            $row = [
                'companyId' => $str($r, 'company_id'),
                'model' => $str($r, 'model'),
                'calls' => $int($r, 'calls'),
                'inputTokens' => $int($r, 'input_tokens'),
                'outputTokens' => $int($r, 'output_tokens'),
                'cacheReadTokens' => $int($r, 'cache_read_tokens'),
                'cacheWriteTokens' => $int($r, 'cache_write_tokens'),
                'costMicros' => $int($r, 'cost_micros'),
                'platformCostMicros' => $int($r, 'platform_cost_micros'),
            ];
            foreach (array_keys($totals) as $key) {
                $totals[$key] += $row[$key];
            }
            $out[] = $row;
        }

        return ['month' => $start->format('Y-m'), 'totals' => $totals, 'rows' => $out];
    }
}
