<?php

namespace App\Domain\Slate\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Platform\Services\Notifications;
use App\Domain\Platform\Services\NotificationType;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectMember;
use App\Domain\Slate\Services\TaskAssignees;
use App\Domain\Tenancy\Services\Companies;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Put people on a project and take them off (P2-02, D4; owners and admins: the policy decided).
 * Only an active membership of this company can be added (C6: the database key is to users, so
 * this check is the rule). Removing deletes the row (P2 = A); the activity log keeps who and when.
 * The person added is told (`added_to_project`, after commit; never the actor).
 */
final class ManageProjectPeople
{
    public function __construct(private readonly Companies $companies, private readonly Activity $activity, private readonly Notifications $notifications) {}

    public function add(Project $project, string $membershipId, string $actorId): void
    {
        if ($project->trashed()) {
            throw new ProjectArchived;
        }
        $member = $this->companies->activeMember($membershipId)
            ?? throw ValidationException::withMessages(['membershipId' => __('slate.validation.person_not_member')]);

        try {
            DB::transaction(function () use ($project, $member, $actorId): void {
                ProjectMember::query()->create(['project_id' => $project->id, 'user_id' => $member['userId'], 'added_by' => $actorId]);
                $this->activity->company(ActivityEvent::ProjectPersonAdded, $actorId, 'project', $project->id, ['person' => $member['userId']]);
                $this->notifications->notify(NotificationType::AddedToProject, $member['userId'], $actorId, $project->company_id, ['project' => $project->id]);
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
        if ($project->trashed()) {
            throw new ProjectArchived;
        }
        DB::transaction(function () use ($project, $userId, $actorId): void {
            $deleted = preg_match('/^[0-9a-f-]{36}$/i', $userId) === 1
                ? ProjectMember::query()->where('project_id', $project->id)->where('user_id', $userId)->delete()
                : 0;
            if ($deleted === 0) {
                throw new NotFoundHttpException;
            }
            $this->activity->company(ActivityEvent::ProjectPersonRemoved, $actorId, 'project', $project->id, ['person' => $userId]);
            // CH-010 K2.
            app(TaskAssignees::class)->sweep([$userId], $project->id);
        });
    }
}
