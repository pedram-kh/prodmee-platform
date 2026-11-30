<?php

namespace App\Domain\Slate\Http\Controllers;

use App\Domain\Slate\Actions\ManageProjectGroups;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Http\Requests\AddProjectGroupRequest;
use App\Domain\Slate\Http\Resources\ProjectGroupResource;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Services\OnProject;
use App\Support\Api\Attributes\ApiErrors;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * The groups on a project (CH-008, G3). The project's own company only (P8 = A): a partner company
 * neither reads nor adds groups (403). Everyone of the company who sees the project reads them;
 * owners and admins add and remove them (`managePeople`).
 */
final class ProjectGroupsController extends SlateController
{
    public function __construct(private readonly OnProject $onProject) {}

    /** The live groups on the project, A–Z, each with how many people it brings. */
    public function index(Project $project): AnonymousResourceCollection
    {
        Gate::authorize('view', $project);
        $this->ownCompanyOnly($project);

        return $this->list($project);
    }

    /** Put a group of this company on the project; the people it brings are told once. Answers the project's groups. */
    #[ApiErrors(ProjectArchived::class)]
    public function store(AddProjectGroupRequest $request, Project $project, ManageProjectGroups $manage): AnonymousResourceCollection
    {
        Gate::authorize('managePeople', $project);
        $this->ownCompanyOnly($project);
        $manage->add($project, $request->string('groupId')->toString(), self::actorId($request));

        return $this->list($project);
    }

    /** Take a group off the project (its people keep what they have themselves). Answers the project's groups. */
    #[ApiErrors(ProjectArchived::class)]
    public function destroy(Request $request, Project $project, string $group, ManageProjectGroups $manage): AnonymousResourceCollection
    {
        Gate::authorize('managePeople', $project);
        $this->ownCompanyOnly($project);
        $manage->remove($project, $group, self::actorId($request));

        return $this->list($project);
    }

    private function list(Project $project): AnonymousResourceCollection
    {
        return ProjectGroupResource::collection($this->onProject->groupsOn($project->company_id, $project->id));
    }

    /** A shared project (a partner's grant): groups are the owner company's own (P8 = A). */
    private function ownCompanyOnly(Project $project): void
    {
        if ($project->partnerGrant !== null) {
            throw new AuthorizationException;
        }
    }
}
