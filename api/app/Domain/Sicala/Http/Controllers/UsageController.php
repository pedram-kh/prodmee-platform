<?php

namespace App\Domain\Sicala\Http\Controllers;

use App\Domain\Sicala\Http\Requests\UsageCallsRequest;
use App\Domain\Sicala\Http\Requests\UsageRequest;
use App\Domain\Sicala\Services\CostDisplay;
use App\Domain\Sicala\Support\Scope;
use App\Domain\Sicala\Support\ScopeResolver;
use App\Domain\Sicala\Usage\UsageReport;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Settings → Sícala → Usage (P1-06, D12). A company's: owners and admins. A person's own: themselves.
 */
final class UsageController extends Controller
{
    public function __construct(private readonly ScopeResolver $scopes, private readonly UsageReport $report, private readonly CostDisplay $costs) {}

    /**
     * A month of Sícala usage: totals, by person, by feature and by model, with the cap. The calls
     * themselves: GET /sicala/usage/calls.
     *
     * @response array{data: array{month: string, capMicros?: int, spentMicros?: int, percent: int, totals: array{calls: int, inputTokens: int, outputTokens: int, cacheReadTokens: int, cacheWriteTokens: int, costMicros?: int}, byPerson: list<array{userId: string|null, name: string|null, calls: int, costMicros?: int, sharePercent: int}>, byFeature: list<array{feature: string, calls: int, costMicros?: int, sharePercent: int}>, byModel: list<array{model: string, calls: int, inputTokens: int, outputTokens: int, cacheReadTokens: int, cacheWriteTokens: int, costMicros?: int, sharePercent: int}>}}
     */
    public function __invoke(UsageRequest $request): JsonResponse
    {
        $scope = $this->allowed($request);

        // CH-007 F7: counts and percentages always; the amounts only while the costs are shown.
        return response()->json(['data' => $this->costs->strip($this->report->month($scope, $request->month()), $this->costs->shown($scope))]);
    }

    /**
     * One page of a month's Sícala calls, newest first (Settings → Sícala → Usage, Recent activity).
     *
     * @response array{data: list<array{createdAt: string, feature: string, model: string, userId: string|null, name: string|null, keySource: string, inputTokens: int, outputTokens: int, costMicros?: int}>, meta: array{nextCursor: string|null}}
     */
    public function calls(UsageCallsRequest $request): JsonResponse
    {
        $scope = $this->allowed($request);
        $page = $this->report->calls($scope, $request->month(), $request->limit());

        return response()->json(['data' => $this->costs->strip($page['items'], $this->costs->shown($scope)), 'meta' => ['nextCursor' => $page['nextCursor']]]);
    }

    /** A company's usage: owners and admins. A person's own: themselves. */
    private function allowed(Request $request): Scope
    {
        $scope = $this->scopes->scope($request);
        if ($scope->isCompany() && $scope->role !== 'owner' && $scope->role !== 'admin') {
            throw new AccessDeniedHttpException;
        }

        return $scope;
    }
}
