<?php

namespace App\Domain\Admin\Http\Controllers;

use App\Domain\Admin\Http\Requests\AdminMonthRequest;
use App\Domain\Sicala\Services\PlatformUsage;
use App\Domain\Tenancy\Services\Companies;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/** Sícala usage across the platform, by company and model, for a month (P1-07, D4, TD-038). */
final class UsageController extends Controller
{
    /**
     * @response array{data: array{month: string, totals: array{calls: int, inputTokens: int, outputTokens: int, cacheReadTokens: int, cacheWriteTokens: int, costMicros: int, platformCostMicros: int}, rows: list<array{companyId: string, companyName: string|null, model: string, calls: int, inputTokens: int, outputTokens: int, cacheReadTokens: int, cacheWriteTokens: int, costMicros: int, platformCostMicros: int}>}}
     */
    public function __invoke(AdminMonthRequest $request, PlatformUsage $usage, Companies $companies): JsonResponse
    {
        $month = $usage->month($request->month());
        $names = $companies->names(array_values(array_unique(array_map(fn (array $r) => $r['companyId'], $month['rows']))));

        return response()->json(['data' => [
            'month' => $month['month'],
            'totals' => $month['totals'],
            'rows' => array_map(fn (array $r): array => ['companyId' => $r['companyId'], 'companyName' => $names[$r['companyId']] ?? null, ...array_diff_key($r, ['companyId' => true])], $month['rows']),
        ]]);
    }
}
