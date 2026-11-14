<?php

namespace App\Domain\Tenancy\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Platform\Services\Notifications;
use App\Domain\Platform\Services\NotificationType;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Exceptions\LastOwner;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Membership;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;

/**
 * Leaving the current company yourself (P1-07, D6; TD-022). Any role may leave, except the last
 * active owner: under the company's row lock (as OwnerGuard), the other active owners are counted
 * from the database. The membership row is removed (an owner can invite you again); `member.left`
 * is recorded and the remaining owners are told (in-app).
 */
final class LeaveCompany
{
    public function __construct(
        private readonly CurrentCompany $current,
        private readonly Activity $activity,
        private readonly Notifications $notifications,
    ) {}

    /** @throws LastOwner */
    public function __invoke(string $userId): void
    {
        $companyId = $this->current->require();
        DB::transaction(function () use ($userId, $companyId): void {
            Company::query()->whereKey($companyId)->lockForUpdate()->firstOrFail();
            $membership = Membership::query()->where('user_id', $userId)->lockForUpdate()->firstOrFail();

            $owners = Membership::query()->where('role', CompanyRole::Owner)->where('status', MembershipStatus::Active)->whereKeyNot($membership->id)->pluck('user_id');
            $isActiveOwner = $membership->role === CompanyRole::Owner && $membership->status === MembershipStatus::Active;
            if ($isActiveOwner && $owners->isEmpty()) {
                throw new LastOwner;
            }

            $membership->delete();
            $this->activity->company(ActivityEvent::MemberLeft, $userId, 'user', $userId);
            foreach ($owners as $ownerId) {
                if (is_string($ownerId)) {
                    $this->notifications->notify(NotificationType::MemberLeft, $ownerId, $userId, $companyId);
                }
            }
        });
    }
}
