<?php

namespace App\Domain\Slate\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A task (CH-010 T2). `dueOn` is a date (the same day for everyone); `overdue` is read in the
 * signed-in person's time zone (P3). `assigneeHasAccess`: false when the assignee no longer sees the
 * task's project (K2), null when nobody is assigned. `project.archived`: an archived project's task
 * is marked (P6).
 *
 * @property-read TaskView $resource
 */
final class TaskResource extends JsonResource
{
    /** @return array{id: string, title: string, description: string|null, status: string, priority: string, dueOn: string|null, overdue: bool, project: array{id: string, title: string, archived: bool}|null, assignee: array{id: string, name: string, photo: array{sm: string, lg: string}|null}|null, assigneeHasAccess: bool|null, createdBy: array{id: string, name: string, photo: array{sm: string, lg: string}|null}|null, commentCount: int, completedAt: string|null, createdAt: string, updatedAt: string, can: array{update: bool, move: bool, comment: bool, delete: bool}} */
    public function toArray(Request $request): array
    {
        $v = $this->resource;
        $t = $v->task;
        $project = $t->project;

        return [
            'id' => $t->id,
            'title' => $t->title,
            'description' => $t->description,
            'status' => $t->status,
            'priority' => $t->priority,
            'dueOn' => $t->due_on?->toDateString(),
            'overdue' => $v->overdue,
            'project' => $project === null ? null : ['id' => $project->id, 'title' => $project->title, 'archived' => $project->trashed()],
            'assignee' => $v->assignee,
            'assigneeHasAccess' => $v->assigneeHasAccess,
            'createdBy' => $v->createdBy,
            'commentCount' => $v->commentCount,
            'completedAt' => $t->completed_at?->toIso8601ZuluString(),
            'createdAt' => $t->created_at->toIso8601ZuluString(),
            'updatedAt' => $t->updated_at->toIso8601ZuluString(),
            'can' => $v->can,
        ];
    }
}
