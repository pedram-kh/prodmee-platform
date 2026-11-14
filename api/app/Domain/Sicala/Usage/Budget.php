<?php

namespace App\Domain\Sicala\Usage;

use App\Domain\Sicala\Models\CompanyUsageEvent;
use App\Domain\Sicala\Models\UserUsageEvent;
use App\Domain\Sicala\Support\Scope;
use App\Domain\Tenancy\Services\Companies;
use Illuminate\Support\Carbon;

/**
 * The monthly cap (P1-06, D9; P4 = A): this UTC month's platform-key spend against the cap. A
 * company's own key does not count toward the platform cap. Companies: the company's cap or the
 * config default ($50); personal: $5.
 */
final class Budget
{
    public function __construct(private readonly Companies $companies) {}

    public function capMicros(Scope $scope): int
    {
        if ($scope->isCompany()) {
            $own = $this->companies->aiSettings()['capMicros'];

            return $own ?? self::int('prodmee.sicala.company_cap_micros');
        }

        return self::int('prodmee.sicala.personal_cap_micros');
    }

    public function spentMicros(Scope $scope, ?Carbon $month = null): int
    {
        $start = ($month ?? now())->copy()->utc()->startOfMonth();
        $end = $start->copy()->addMonth();
        $query = $scope->isCompany()
            ? CompanyUsageEvent::query()
            : UserUsageEvent::query()->where('user_id', $scope->userId);

        return (int) $query->where('key_source', KeyResolver::PLATFORM)
            ->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->sum('cost_micros');
    }

    /** Percent of the cap used this month (0 when the cap is 0, which refuses every call). */
    public function percent(Scope $scope): int
    {
        $cap = $this->capMicros($scope);

        return $cap <= 0 ? 100 : (int) floor($this->spentMicros($scope) * 100 / $cap);
    }

    public function reached(Scope $scope, string $keySource): bool
    {
        if ($keySource === KeyResolver::COMPANY) {
            return false;
        }

        return $this->spentMicros($scope) >= $this->capMicros($scope);
    }

    /** The first day of next month (UTC), when the cap resets. */
    public static function resetsOn(): Carbon
    {
        return now()->utc()->startOfMonth()->addMonth();
    }

    private static function int(string $key): int
    {
        $value = config($key);

        return is_int($value) ? $value : 0;
    }
}
