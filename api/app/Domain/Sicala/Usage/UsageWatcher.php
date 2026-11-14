<?php

namespace App\Domain\Sicala\Usage;

use App\Domain\Platform\Services\Notifications;
use App\Domain\Platform\Services\NotificationType;
use App\Domain\Sicala\Support\Scope;
use App\Domain\Tenancy\Services\Companies;
use Illuminate\Support\Facades\Cache;

/**
 * The 80% warning (P1-06, P4 = A): when a company's platform-key spend this month reaches 80% of
 * its cap, its owners and admins get one notification, once per month (Cache::add is atomic, so two
 * calls crossing the line together send it once). The panel shows the warning line on its own.
 */
final class UsageWatcher
{
    public function __construct(private readonly Budget $budget, private readonly Companies $companies, private readonly Notifications $notifications) {}

    public function after(Scope $scope, string $keySource): void
    {
        if (! $scope->isCompany() || $keySource !== KeyResolver::PLATFORM) {
            return;
        }
        $threshold = config('prodmee.sicala.warning_percent');
        if ($this->budget->percent($scope) < (is_int($threshold) ? $threshold : 80)) {
            return;
        }
        $month = now()->utc()->format('Y-m');
        if (! Cache::add('sicala:warned:'.$scope->companyId.':'.$month, true, Budget::resetsOn()->addDay())) {
            return;
        }
        foreach ($this->companies->managerIds() as $userId) {
            $this->notifications->notify(NotificationType::SicalaUsageWarning, $userId, null, $scope->companyId);
        }
    }
}
