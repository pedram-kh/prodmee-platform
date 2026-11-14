<?php

namespace App\Domain\Sicala\Http\Controllers;

use App\Domain\Sicala\Http\Requests\UsageRequest;
use App\Domain\Sicala\Support\ScopeResolver;
use App\Domain\Sicala\Usage\UsageReport;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Settings → Sícala → Usage (P1-06, D12). A company's: owners and admins. A person's own: themselves.
 */
final class UsageController extends Controller
{
    public function __construct(private readonly ScopeResolver $scopes, private readonly UsageReport $report) {}

    /**
     * A month of Sícala usage: totals, by person, by feature and the most recent calls, with the cap.
     *
     * @response array{data: array{month: string, capMicros: int, spentMicros: int, percent: int, totals: array{calls: int, inputTokens: int, outputTokens: int, cacheReadTokens: int, cacheWriteTokens: int, costMicros: int}, byPerson: list<array{userId: string|null, name: string|null, calls: int, costMicros: int}>, byFeature: list<array{feature: string, calls: int, costMicros: int}>, byModel: list<array{model: string, calls: int, inputTokens: int, outputTokens: int, cacheReadTokens: int, cacheWriteTokens: int, costMicros: int}>, recent: list<array{createdAt: string, feature: string, model: string, userId: string|null, name: string|null, keySource: string, inputTokens: int, outputTokens: int, costMicros: int}>}}
     */
    public function __invoke(UsageRequest $request): JsonResponse
    {
        $scope = $this->scopes->scope($request);
        if ($scope->isCompany() && $scope->role !== 'owner' && $scope->role !== 'admin') {
            throw new AccessDeniedHttpException;
        }

        return response()->json(['data' => $this->report->month($scope, $request->month())]);
    }
}
