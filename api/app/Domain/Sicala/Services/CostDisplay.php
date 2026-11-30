<?php

namespace App\Domain\Sicala\Services;

use App\Domain\Platform\Services\Flags;
use App\Domain\Sicala\Support\Scope;
use App\Domain\Sicala\Support\ScopeResolver;
use App\Domain\Sicala\Usage\Budget;
use App\Domain\Sicala\Usage\KeyResolver;
use Illuminate\Http\Request;

/**
 * Whether a company sees Sícala's money amounts (CH-007 F7, Pedram 2026-11-30). The company flag
 * `sicala.show_costs` is off by default and set only by a platform admin (console or
 * `feature:set`). While it is off, no money amount reaches the company's people: the API leaves
 * every amount out (omitted on the server, not hidden in the page), and a warning says what part
 * of this month's allowance something will use instead. Personal Sícala (no company) is a
 * person's own allowance and keeps its amounts (plan P1 = A). The platform admin console reads
 * costs elsewhere (PlatformUsage) and always shows them.
 */
final class CostDisplay
{
    public const FLAG = 'sicala.show_costs';

    /** The money fields of Sícala's payloads, left out while costs are hidden. */
    public const MONEY = ['capMicros', 'spentMicros', 'costMicros', 'firstMicros', 'cachedMicros', 'micros', 'remainingMicros', 'currency'];

    public function __construct(
        private readonly Flags $flags,
        private readonly ScopeResolver $scopes,
        private readonly Budget $budget,
        private readonly KeyResolver $keys,
    ) {}

    public function shown(Scope $scope): bool
    {
        return $scope->companyId === null || $this->flags->active(self::FLAG, $scope->companyId);
    }

    public function shownFor(Request $request): bool
    {
        return $this->shown($this->scopes->scope($request));
    }

    /**
     * What part of this month's allowance `micros` would use, in whole percent rounded up (any
     * cost shows at least 1). Null with the company's own key (the platform allowance does not
     * apply) or with no key.
     */
    public function percentOfAllowance(Scope $scope, int $micros): ?int
    {
        $key = $this->keys->for($scope);
        if ($key === null || $key->source === KeyResolver::COMPANY) {
            return null;
        }
        $cap = $this->budget->capMicros($scope);
        if ($cap <= 0) {
            return 100;
        }

        return $micros <= 0 ? 0 : max(1, (int) ceil($micros * 100 / $cap));
    }

    public function percentOfAllowanceFor(Request $request, int $micros): ?int
    {
        return $this->percentOfAllowance($this->scopes->scope($request), $micros);
    }

    /**
     * The payload without its money fields, at any depth, when costs are hidden for this request.
     *
     * @template T of array<array-key, mixed>
     *
     * @param  T  $data
     * @return T
     */
    public function strip(array $data, bool $shown): array
    {
        if ($shown) {
            return $data;
        }
        $out = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array($key, self::MONEY, true)) {
                continue;
            }
            $out[$key] = is_array($value) ? $this->strip($value, false) : $value;
        }

        /** @var T $out the same shape, its money keys absent (documented optional where it is used) */
        return $out;
    }
}
