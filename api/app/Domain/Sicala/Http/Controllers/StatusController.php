<?php

namespace App\Domain\Sicala\Http\Controllers;

use App\Domain\Platform\Services\Flags;
use App\Domain\Sicala\Conversations\TurnRunner;
use App\Domain\Sicala\Services\CostDisplay;
use App\Domain\Sicala\Support\ScopeResolver;
use App\Domain\Sicala\Usage\Budget;
use App\Domain\Sicala\Usage\KeyResolver;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Whether Sícala can be used here, and this month's budget (P1-06, D9-D11): what the panel needs to
 * show itself, a "not set up" notice, or the 80% warning.
 */
final class StatusController extends Controller
{
    public function __construct(
        private readonly ScopeResolver $scopes,
        private readonly Flags $flags,
        private readonly KeyResolver $keys,
        private readonly Budget $budget,
        private readonly TurnRunner $turns,
        private readonly CostDisplay $costs,
    ) {}

    /**
     * Sícala's status here: on or off, configured, the model, and this month's budget.
     *
     * @response array{data: array{enabled: bool, configured: bool, keySource: string|null, model: string, capMicros?: int, spentMicros?: int, percent: int, warning: bool, reached: bool, resetsOn: string}}
     */
    public function __invoke(Request $request): JsonResponse
    {
        $scope = $this->scopes->scope($request);
        $enabled = $scope->companyId === null || $this->flags->active('sicala.enabled', $scope->companyId);
        $key = $this->keys->for($scope);
        $warning = config('prodmee.sicala.warning_percent');
        $percent = $this->budget->percent($scope);
        $own = $key?->source === KeyResolver::COMPANY;

        // CH-007 F7: no money amount while the company's costs are hidden (the percent stays).
        return response()->json(['data' => $this->costs->strip([
            'enabled' => $enabled,
            'configured' => $key !== null,
            'keySource' => $key?->source,
            'model' => $this->turns->model($scope),
            'capMicros' => $this->budget->capMicros($scope),
            'spentMicros' => $this->budget->spentMicros($scope),
            'percent' => $percent,
            // With the company's own key the platform cap does not apply (P4 = A).
            'warning' => ! $own && $percent >= (is_int($warning) ? $warning : 80),
            'reached' => $key !== null && $this->budget->reached($scope, $key->source),
            'resetsOn' => Budget::resetsOn()->toDateString(),
        ], $this->costs->shown($scope))]);
    }
}
