<?php

namespace App\Domain\Slate\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Platform\Services\Notifications;
use App\Domain\Platform\Services\NotificationType;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Models\PartnerProjectMember;
use App\Domain\Slate\Models\Project;
use App\Domain\Tenancy\Services\Companies;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The partner's own people on a shared project (P2-02 half 2, D9, P16 = B, P19 = A): its owners and
 * admins put its active **members** on it (never its externals) and take them off; recorded in the
 * partner's log only; the person is told. Rows are the partner's (scope C, current company). Adding
 * waits for an archived project to be restored (C5); removing does not.
 */
final class ManagePartnerPeople
{
    public function __construct(
        private readonly CurrentCompany $current,
        private readonly Companies $companies,
        private readonly Activity $activity,
        private readonly Notifications $notifications,
    ) {}

    public function add(Project $project, string $membershipId, string $actorId): void
    {
        $grant = $project->partnerGrant ?? throw new NotFoundHttpException;
        if ($project->trashed()) {
            throw new ProjectArchived;
        }
        $member = $this->companies->activeMember($membershipId);
        if ($member === null || $member['role'] === 'external') {
            throw ValidationException::withMessages(['membershipId' => __('slate.validation.partner_person_not_member')]);
        }
        try {
            DB::transaction(function () use ($grant, $member, $actorId, $project): void {
                PartnerProjectMember::query()->create(['partnership_id' => $grant->grantId, 'user_id' => $member['userId'], 'added_by' => $actorId]);
                $this->activity->company(ActivityEvent::ProjectPartnerPersonAdded, $actorId, 'partnership', $grant->grantId, ['partnership' => $grant->grantId, 'person' => $member['userId']]);
                $this->notifications->notify(NotificationType::AddedToProject, $member['userId'], $actorId, $this->current->require(), ['project' => $project->id]);
            });
        } catch (QueryException $e) {
            if ($e->getCode() === '23505') {
                throw ValidationException::withMessages(['membershipId' => __('slate.validation.person_already_on')]);
            }
            throw $e;
        }
    }

    public function remove(Project $project, string $userId, string $actorId): void
    {
        $grant = $project->partnerGrant ?? throw new NotFoundHttpException;
        DB::transaction(function () use ($grant, $userId, $actorId): void {
            $deleted = preg_match('/^[0-9a-f-]{36}$/i', $userId) === 1
                ? PartnerProjectMember::query()->where('partnership_id', $grant->grantId)->where('user_id', $userId)->delete()
                : 0;
            if ($deleted === 0) {
                throw new NotFoundHttpException;
            }
            $this->activity->company(ActivityEvent::ProjectPartnerPersonRemoved, $actorId, 'partnership', $grant->grantId, ['partnership' => $grant->grantId, 'person' => $userId]);
        });
    }
}
