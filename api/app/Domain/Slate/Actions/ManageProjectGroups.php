<?php

namespace App\Domain\Slate\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Platform\Services\Notifications;
use App\Domain\Platform\Services\NotificationType;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectGroup;
use App\Domain\Slate\Services\OnProject;
use App\Domain\Slate\Services\TaskAssignees;
use App\Domain\Tenancy\Services\Groups;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A group on a project (CH-008, G3; owners and admins: the policy's `managePeople` decided). Only a
 * live group of the project's own company (P8 = A: never on a project shared with this company; the
 * route reaches the company's own projects only, and the database keys keep both sides in one
 * company). Adding tells each person the group brings who was not on the project before, once
 * (P3 = A: `added_to_project`); removing tells nobody (as for a person today).
 */
final class ManageProjectGroups
{
    public function __construct(
        private readonly Groups $groups,
        private readonly OnProject $onProject,
        private readonly Activity $activity,
        private readonly Notifications $notifications,
    ) {}

    public function add(Project $project, string $groupId, string $actorId): void
    {
        if ($project->trashed()) {
            throw new ProjectArchived;
        }
        if ($this->groups->live($groupId) === null) {
            throw ValidationException::withMessages(['groupId' => __('groups.validation.not_found')]);
        }
        try {
            DB::transaction(function () use ($project, $groupId, $actorId): void {
                $before = $this->onProject->userIds($project->company_id, $project->id);
                ProjectGroup::query()->create(['project_id' => $project->id, 'group_id' => $groupId, 'added_by' => $actorId]);
                $this->activity->company(ActivityEvent::ProjectGroupAdded, $actorId, 'project', $project->id, ['group' => $groupId]);
                $after = $this->onProject->userIds($project->company_id, $project->id);
                foreach (array_diff($after, $before) as $userId) {
                    $this->notifications->notify(NotificationType::AddedToProject, $userId, $actorId, $project->company_id, ['project' => $project->id]);
                }
            });
        } catch (QueryException $e) {
            if ($e->getCode() === '23505') {
                throw ValidationException::withMessages(['groupId' => __('groups.validation.already_on')]);
            }
            throw $e;
        }
    }

    public function remove(Project $project, string $groupId, string $actorId): void
    {
        if ($project->trashed()) {
            throw new ProjectArchived;
        }
        DB::transaction(function () use ($project, $groupId, $actorId): void {
            $deleted = preg_match('/^[0-9a-f-]{36}$/i', $groupId) === 1
                ? ProjectGroup::query()->where('project_id', $project->id)->where('group_id', $groupId)->delete()
                : 0;
            if ($deleted === 0) {
                throw new NotFoundHttpException;
            }
            $this->activity->company(ActivityEvent::ProjectGroupRemoved, $actorId, 'project', $project->id, ['group' => $groupId]);
            // CH-010 K2.
            app(TaskAssignees::class)->sweep(null, $project->id);
        });
    }
}
