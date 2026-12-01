<?php

namespace App\Domain\Tenancy\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Platform\Services\Notifications;
use App\Domain\Platform\Services\NotificationType;
use App\Domain\Slate\Services\TaskAssignees;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Models\Membership;
use Illuminate\Support\Facades\Log;

/**
 * Disable a member: they lose access to this company at once; their account is unchanged. The recorder is called from this action, inside the guard's
 * transaction (P1-05, D2, P14 = A); never from a controller.
 */
final class DisableMember
{
    public function __construct(private readonly OwnerGuard $guard, private readonly Activity $activity, private readonly Notifications $notifications) {}

    public function __invoke(Membership $member, string $actorId): Membership
    {
        $updated = $this->guard->change($member->id, function (Membership $m) use ($actorId): void {
            $m->status = MembershipStatus::Disabled;
            $this->activity->company(ActivityEvent::MemberDisabled, $actorId, 'membership', $m->id);
        });
        // After commit; never the actor (P1-05, D5).
        $this->notifications->notify(NotificationType::MembershipDisabled, $updated->user_id, $actorId, $updated->company_id);
        // CH-010 K2: their tasks' creators are told once that the assignee no longer has access.
        app(TaskAssignees::class)->sweep([$updated->user_id]);
        Log::info('company.member.disabled', ['company_id' => $updated->company_id, 'membership_id' => $updated->id, 'actor_id' => $actorId]);

        return $updated;
    }
}
