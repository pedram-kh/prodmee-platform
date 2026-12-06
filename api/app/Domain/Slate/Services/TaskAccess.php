<?php

namespace App\Domain\Slate\Services;

use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\Task;
use App\Domain\Tenancy\Services\Companies;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who sees and who changes a task (CH-010 T2, T7; plan P1 = A). The one rule, used by the routes,
 * the board's badge, Home's block, the notices and Sícala's tools:
 *
 * - Only the company's own owners, admins and members (never an external, never a partner company's
 *   people inside a grant, never a public reader).
 * - A task on a project: whoever sees the project (`ProjectAccess`, so `OnProject`, groups included),
 *   archived projects included (P6). A task without a project: every owner, admin and member.
 * - Change its fields (and its people): its creator, any of its assignees, owners and admins. Move its
 *   status and comment: anyone who sees it. Delete: its creator, owners and admins.
 * - K2, per person (CH-011 X3): a task on a project is given only to people who see that project; an
 *   assignee who later loses access no longer sees the task (the rule above), and `assigneesSee()`
 *   says so, person by person, to the others.
 */
final class TaskAccess
{
    private const INTERNAL = ['owner', 'admin', 'member'];

    public function __construct(
        private readonly CurrentCompany $current,
        private readonly ProjectAccess $projects,
        private readonly Companies $companies,
        private readonly OnProject $onProject,
    ) {}

    /** An owner, admin or member of the current company, as themself (no grant, no public read). */
    public function internal(): bool
    {
        return $this->current->partnerGrant() === null
            && $this->current->userId() !== null
            && in_array($this->current->role(), self::INTERNAL, true);
    }

    /**
     * Limit a task query to the tasks the current person sees.
     *
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    public function visible(Builder $query): Builder
    {
        if (! $this->internal()) {
            return $query->whereRaw('false');
        }
        if ($this->projects->manages()) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q
            ->whereNull('tasks.project_id')
            ->orWhereIn('tasks.project_id', $this->projects->visible(Project::query()->withTrashed())->select('projects.id')));
    }

    public function sees(Task $task): bool
    {
        if (! $this->internal() || $task->company_id !== $this->current->id()) {
            return false;
        }

        return $task->project_id === null || $this->projects->find($task->project_id) !== null;
    }

    public function mayEdit(Task $task): bool
    {
        $me = $this->current->userId();

        return $this->sees($task) && ($task->created_by === $me || ($me !== null && in_array($me, $task->assigneeIds(), true)) || $this->projects->manages());
    }

    public function mayDelete(Task $task): bool
    {
        return $this->sees($task) && ($task->created_by === $this->current->userId() || $this->projects->manages());
    }

    /**
     * K2: whether this person may be given a task on this project (or on none): an active owner or
     * admin of the company; a member on the project (directly or through a group), or any member for a
     * task without a project. Never an external.
     */
    public function assignable(?string $projectId, string $userId): bool
    {
        $role = $this->companies->activeRoles([$userId])[$userId] ?? null;
        if (in_array($role, ['owner', 'admin'], true)) {
            return true;
        }
        if ($role !== 'member') {
            return false;
        }
        if ($projectId === null) {
            return true;
        }
        $project = Project::query()->withTrashed()->find($projectId);

        return $project !== null && $this->onProject->is($project, $userId);
    }

    /**
     * For each task, whether each of its people still sees it (K2: "no longer has access" is shown to
     * the others, person by person). In a fixed number of queries; the tasks' `assignees` are loaded.
     *
     * @param  list<Task>  $tasks
     * @return array<string, array<string, bool>> task id => user id => sees it
     */
    public function assigneesSee(array $tasks): array
    {
        $people = [];
        foreach ($tasks as $t) {
            foreach ($t->assigneeIds() as $userId) {
                $people[$userId] = true;
            }
        }
        if ($people === []) {
            return [];
        }
        $roles = $this->companies->activeRoles(array_keys($people));
        $projectIds = array_values(array_unique(array_filter(array_map(fn (Task $t) => $t->project_id, $tasks), 'is_string')));
        $on = [];
        if ($projectIds !== []) {
            foreach ($this->onProject->people($this->current->require(), $projectIds) as $projectId => $list) {
                foreach ($list as $p) {
                    $on[$projectId][$p['userId']] = true;
                }
            }
        }
        $out = [];
        foreach ($tasks as $t) {
            foreach ($t->assigneeIds() as $userId) {
                $role = $roles[$userId] ?? null;
                $out[$t->id][$userId] = in_array($role, ['owner', 'admin'], true)
                    || ($role === 'member' && ($t->project_id === null || isset($on[$t->project_id][$userId])));
            }
        }

        return $out;
    }
}
