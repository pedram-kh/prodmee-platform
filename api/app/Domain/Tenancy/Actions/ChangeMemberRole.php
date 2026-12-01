<?php

namespace App\Domain\Tenancy\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Platform\Services\Notifications;
use App\Domain\Platform\Services\NotificationType;
use App\Domain\Slate\Services\TaskAssignees;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Membership;
use Illuminate\Support\Facades\Log;

/**
 * Change a member's role (only owners grant or change the owner role: the policy decided). The recorder is called from this action, inside the guard's
 * transaction (P1-05, D2, P14 = A); never from a controller.
 */
final class ChangeMemberRole
{
    public function __construct(private readonly OwnerGuard $guard, private readonly Activity $activity, private readonly Notifications $notifications) {}

    public function __invoke(Membership $member, CompanyRole $to, string $actorId): Membership
    {
        $from = null;
        $updated = $this->guard->change($member->id, function (Membership $m) use ($actorId, $to, &$from): void {
            $from = $m->role;
            $m->role = $to;
            // CH-008 (G2, C2): an external is in no group; left in the same transaction.
            if ($to === CompanyRole::External) {
                ManageGroups::leaveAllGroups($m);
            }
            $this->activity->company(ActivityEvent::MemberRoleChanged, $actorId, 'membership', $m->id, ['from' => $from->value, 'to' => $to->value]);
        });
        // After commit; never the actor (P1-05, D5).
        $this->notifications->notify(NotificationType::RoleChanged, $updated->user_id, $actorId, $updated->company_id, ['role' => $to->value]);
        // CH-010 K2: a role change to external takes every project task away from them.
        if ($to === CompanyRole::External) {
            app(TaskAssignees::class)->sweep([$updated->user_id]);
        }
        Log::info('company.member.role_changed', ['company_id' => $updated->company_id, 'membership_id' => $updated->id, 'actor_id' => $actorId] + ['from' => $from?->value, 'to' => $to->value]);

        return $updated;
    }
}
