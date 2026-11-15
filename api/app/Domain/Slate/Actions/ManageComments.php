<?php

namespace App\Domain\Slate\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectComment;
use Illuminate\Support\Facades\DB;

/**
 * Internal comments (P2-01, D7, P8 = A, P9 = A): add (the row records who and when), delete (soft;
 * the author, an owner or an admin, decided by the policy; project.comment_deleted recorded). No
 * edit. Never shown outside the company.
 */
final class ManageComments
{
    public function __construct(private readonly Activity $activity) {}

    public function add(Project $project, string $body, string $actorId): ProjectComment
    {
        if ($project->trashed()) {
            throw new ProjectArchived;
        }

        return ProjectComment::query()->create(['project_id' => $project->id, 'author_id' => $actorId, 'body' => trim($body)]);
    }

    public function delete(Project $project, ProjectComment $comment, string $actorId): void
    {
        if ($project->trashed()) {
            throw new ProjectArchived;
        }
        DB::transaction(function () use ($project, $comment, $actorId): void {
            $comment->deleted_by = $actorId;
            $comment->save();
            $comment->delete();
            $this->activity->company(ActivityEvent::ProjectCommentDeleted, $actorId, 'project', $project->id);
        });
    }
}
