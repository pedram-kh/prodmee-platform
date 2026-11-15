<?php

namespace App\Domain\Slate\Policies;

use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectComment;
use App\Domain\Slate\Services\ProjectAccess;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Projects (P2-01, D3, D7). Visibility is ProjectAccess's one rule; every ability below starts from
 * it, so P2-02 narrows them all at once. Changing a project needs it to be live (not archived);
 * the actions answer 409 project_archived for an archived one, after the policy.
 */
final class ProjectPolicy
{
    public function __construct(private readonly ProjectAccess $access) {}

    /** Everyone with a membership may ask; an external gets an empty list (P7 = A). */
    public function viewAny(Authenticatable $user): bool
    {
        return true;
    }

    public function view(Authenticatable $user, Project $project): bool
    {
        return $this->access->seesProjects();
    }

    public function create(Authenticatable $user): bool
    {
        return $this->access->seesProjects();
    }

    /** Edit fields, move the stage, tick the checklist, comment, add and remove links. */
    public function update(Authenticatable $user, Project $project): bool
    {
        return $this->access->seesProjects();
    }

    public function archive(Authenticatable $user, Project $project): bool
    {
        return $this->access->seesProjects() && $this->access->manages();
    }

    public function restore(Authenticatable $user, Project $project): bool
    {
        return $this->archive($user, $project);
    }

    /** The author, or an owner or admin (P9 = A). */
    public function deleteComment(Authenticatable $user, Project $project, ProjectComment $comment): bool
    {
        return $this->access->seesProjects()
            && ($comment->author_id === $user->getAuthIdentifier() || $this->access->manages());
    }
}
