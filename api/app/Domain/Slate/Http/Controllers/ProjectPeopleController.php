<?php

namespace App\Domain\Slate\Http\Controllers;

use App\Domain\Slate\Actions\ManageProjectPeople;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Http\Requests\AddProjectPersonRequest;
use App\Domain\Slate\Http\Resources\ProjectPersonResource;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Services\ProjectPeople;
use App\Support\Api\Attributes\ApiErrors;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Who is on a project (P2-02, D4, D5). Everyone who sees the project sees its people (names and
 * photos, never emails); owners and admins add and remove them.
 */
final class ProjectPeopleController extends SlateController
{
    public function __construct(private readonly ProjectPeople $people) {}

    /**
     * The people on the project, in the order they were added.
     */
    public function index(Project $project): AnonymousResourceCollection
    {
        Gate::authorize('view', $project);

        return $this->list($project);
    }

    /**
     * Put an active member of this company on the project (owners and admins); they are told.
     * Answers the project's people.
     */
    #[ApiErrors(ProjectArchived::class)]
    public function store(AddProjectPersonRequest $request, Project $project, ManageProjectPeople $manage): AnonymousResourceCollection
    {
        Gate::authorize('managePeople', $project);
        $manage->add($project, $request->string('membershipId')->toString(), self::actorId($request));

        return $this->list($project);
    }

    /**
     * Take a person off the project (owners and admins). Answers the project's people.
     */
    #[ApiErrors(ProjectArchived::class)]
    public function destroy(Request $request, Project $project, string $user, ManageProjectPeople $manage): AnonymousResourceCollection
    {
        Gate::authorize('managePeople', $project);
        $manage->remove($project, $user, self::actorId($request));

        return $this->list($project);
    }

    /**
     * The people, and (walk G1) the companies whose people see the project, the owner first, so the
     * list is grouped by company.
     */
    private function list(Project $project): AnonymousResourceCollection
    {
        $companies = [];
        foreach ($this->people->companiesOf($project) as $c) {
            $companies[] = ['id' => $c['id'], 'name' => $c['name']];
        }

        return ProjectPersonResource::collection($this->people->of($project))
            ->additional(['meta' => ['companies' => $companies]]);
    }
}
