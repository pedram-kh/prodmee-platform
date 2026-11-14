<?php

namespace App\Domain\Tenancy\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Platform\Services\Notifications;
use App\Domain\Platform\Services\NotificationType;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Enums\CompanyStatus;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Membership;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Suspend or reactivate a company (P1-07, D4; P9 = A). The status changes on the platform's
 * `companies` row; inside that company (setter S6) the change is recorded in its own activity and
 * each active owner is notified (in-app and email), because the owners of a suspended company
 * cannot open its activity. Also recorded on the platform. A suspended company is refused on its
 * members' next request by `SetCurrentCompany` (no new gate). Returns false when nothing changed.
 */
final class SetCompanyStatus
{
    public function __construct(
        private readonly CurrentCompany $current,
        private readonly Activity $activity,
        private readonly Notifications $notifications,
    ) {}

    public function __invoke(string $companyId, CompanyStatus $to, string $actorId): bool
    {
        $changed = DB::transaction(function () use ($companyId, $to, $actorId): bool {
            $company = Company::query()->whereKey($companyId)->lockForUpdate()->firstOrFail();
            if ($company->status === $to) {
                return false;
            }
            $company->status = $to;
            $company->save();

            $event = $to === CompanyStatus::Suspended ? ActivityEvent::CompanySuspended : ActivityEvent::CompanyReactivated;
            $type = $to === CompanyStatus::Suspended ? NotificationType::CompanySuspended : NotificationType::CompanyReactivated;
            $this->current->runAs($company->id, function () use ($event, $type, $actorId, $company): void {
                $this->activity->company($event, $actorId, 'company', $company->id);
                $owners = Membership::query()->where('role', CompanyRole::Owner)->where('status', MembershipStatus::Active)->pluck('user_id');
                foreach ($owners as $ownerId) {
                    if (is_string($ownerId)) {
                        $this->notifications->notify($type, $ownerId, null, $company->id);
                    }
                }
            });
            $this->activity->platform($event, $actorId, 'company', $company->id);

            return true;
        });

        Log::info('company.status_changed', ['company_id' => $companyId, 'to' => $to->value, 'actor_id' => $actorId, 'changed' => $changed]);

        return $changed;
    }
}
