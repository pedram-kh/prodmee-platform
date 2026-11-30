<?php

namespace App\Domain\Sicala\Usage;

use App\Domain\Identity\Services\Accounts;
use App\Domain\Sicala\Models\CompanyUsageEvent;
use App\Domain\Sicala\Models\UsageEvent;
use App\Domain\Sicala\Models\UserUsageEvent;
use App\Domain\Sicala\Support\Scope;
use Illuminate\Support\Carbon;

/**
 * A month of Sícala usage (P1-06, D12; the prototype's Settings → Usage, 4198–4217): totals, by
 * person, by feature and by model (added on Pedram's walk, W9); the calls themselves are paged
 * (calls(), also added on the walk). Names are resolved when read. Usage is a billing
 * record: there is no reset.
 */
final class UsageReport
{
    public function __construct(private readonly Budget $budget, private readonly Accounts $accounts) {}

    /**
     * @return array{month: string, capMicros: int, spentMicros: int, percent: int, totals: array{calls: int, inputTokens: int, outputTokens: int, cacheReadTokens: int, cacheWriteTokens: int, costMicros: int}, byPerson: list<array{userId: string|null, name: string|null, calls: int, costMicros: int, sharePercent: int}>, byFeature: list<array{feature: string, calls: int, costMicros: int, sharePercent: int}>, byModel: list<array{model: string, calls: int, inputTokens: int, outputTokens: int, cacheReadTokens: int, cacheWriteTokens: int, costMicros: int, sharePercent: int}>}
     */
    public function month(Scope $scope, Carbon $month): array
    {
        $start = $month->copy()->utc()->startOfMonth();
        $end = $start->copy()->addMonth();
        $query = fn () => ($scope->isCompany() ? CompanyUsageEvent::query() : UserUsageEvent::query()->where('user_id', $scope->userId))
            ->where('created_at', '>=', $start)->where('created_at', '<', $end);

        /** @var list<UsageEvent> $rows */
        $rows = array_values($query()->orderByDesc('created_at')->orderByDesc('id')->get()->all());
        $names = [];
        foreach ($this->accounts->summaries(array_values(array_unique(array_filter(array_map(fn (UsageEvent $r) => $r->user_id, $rows))))) as $id => $ref) {
            $names[$id] = $ref->name;
        }

        $totals = ['calls' => 0, 'inputTokens' => 0, 'outputTokens' => 0, 'cacheReadTokens' => 0, 'cacheWriteTokens' => 0, 'costMicros' => 0];
        $byPerson = [];
        $byFeature = [];
        $byModel = [];
        foreach ($rows as $r) {
            $totals['calls']++;
            $totals['inputTokens'] += $r->input_tokens;
            $totals['outputTokens'] += $r->output_tokens;
            $totals['cacheReadTokens'] += $r->cache_read_tokens;
            $totals['cacheWriteTokens'] += $r->cache_write_5m_tokens + $r->cache_write_1h_tokens;
            $totals['costMicros'] += $r->cost_micros;
            $person = $r->user_id ?? '';
            $byPerson[$person] ??= ['userId' => $r->user_id, 'name' => $r->user_id === null ? null : ($names[$r->user_id] ?? null), 'calls' => 0, 'costMicros' => 0];
            $byPerson[$person]['calls']++;
            $byPerson[$person]['costMicros'] += $r->cost_micros;
            $byFeature[$r->feature] ??= ['feature' => $r->feature, 'calls' => 0, 'costMicros' => 0];
            $byFeature[$r->feature]['calls']++;
            $byFeature[$r->feature]['costMicros'] += $r->cost_micros;
            $byModel[$r->model] ??= ['model' => $r->model, 'calls' => 0, 'inputTokens' => 0, 'outputTokens' => 0, 'cacheReadTokens' => 0, 'cacheWriteTokens' => 0, 'costMicros' => 0];
            $byModel[$r->model]['calls']++;
            $byModel[$r->model]['inputTokens'] += $r->input_tokens;
            $byModel[$r->model]['outputTokens'] += $r->output_tokens;
            $byModel[$r->model]['cacheReadTokens'] += $r->cache_read_tokens;
            $byModel[$r->model]['cacheWriteTokens'] += $r->cache_write_5m_tokens + $r->cache_write_1h_tokens;
            $byModel[$r->model]['costMicros'] += $r->cost_micros;
        }
        $sort = fn (array $a, array $b): int => $b['costMicros'] <=> $a['costMicros'];
        $byPerson = array_values($byPerson);
        usort($byPerson, $sort);
        $byFeature = array_values($byFeature);
        usort($byFeature, $sort);
        $byModel = array_values($byModel);
        usort($byModel, $sort);
        // CH-007 F7: each row's share of the month's cost, in whole percent (shown when the amounts
        // are not).
        $total = $totals['costMicros'];
        $share = fn (int $cost): int => $total > 0 ? (int) round($cost * 100 / $total) : 0;
        foreach ($byPerson as $i => $row) {
            $byPerson[$i]['sharePercent'] = $share($row['costMicros']);
        }
        foreach ($byFeature as $i => $row) {
            $byFeature[$i]['sharePercent'] = $share($row['costMicros']);
        }
        foreach ($byModel as $i => $row) {
            $byModel[$i]['sharePercent'] = $share($row['costMicros']);
        }

        return [
            'month' => $start->format('Y-m'),
            'capMicros' => $this->budget->capMicros($scope),
            'spentMicros' => $this->budget->spentMicros($scope, $start),
            'percent' => $this->budget->percent($scope),
            'totals' => $totals,
            'byPerson' => $byPerson,
            'byFeature' => $byFeature,
            'byModel' => $byModel,
        ];
    }

    /**
     * One page of the month's calls, newest first (cursor pagination). The cursor is read from the
     * request (`?cursor=`), as Laravel's cursor paginator does.
     *
     * @return array{items: list<array{createdAt: string, feature: string, model: string, userId: string|null, name: string|null, keySource: string, inputTokens: int, outputTokens: int, costMicros: int}>, nextCursor: string|null}
     */
    public function calls(Scope $scope, Carbon $month, int $limit): array
    {
        $start = $month->copy()->utc()->startOfMonth();
        $end = $start->copy()->addMonth();
        $page = ($scope->isCompany() ? CompanyUsageEvent::query() : UserUsageEvent::query()->where('user_id', $scope->userId))
            ->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->orderByDesc('created_at')->orderByDesc('id')->cursorPaginate($limit);
        /** @var list<UsageEvent> $rows */
        $rows = array_values($page->items());
        $names = [];
        foreach ($this->accounts->summaries(array_values(array_unique(array_filter(array_map(fn (UsageEvent $r) => $r->user_id, $rows))))) as $id => $ref) {
            $names[$id] = $ref->name;
        }

        return [
            'items' => array_map(fn (UsageEvent $r): array => [
                'createdAt' => $r->created_at->toIso8601String(),
                'feature' => $r->feature,
                'model' => $r->model,
                'userId' => $r->user_id,
                'name' => $r->user_id === null ? null : ($names[$r->user_id] ?? null),
                'keySource' => $r->key_source,
                'inputTokens' => $r->input_tokens,
                'outputTokens' => $r->output_tokens,
                'costMicros' => $r->cost_micros,
            ], $rows),
            'nextCursor' => $page->nextCursor()?->encode(),
        ];
    }
}
