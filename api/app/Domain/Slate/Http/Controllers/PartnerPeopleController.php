<?php

namespace App\Domain\Slate\Http\Controllers;

use App\Domain\Identity\Services\Profiles;
use App\Domain\Slate\Actions\ManagePartnerPeople;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Http\Requests\AddProjectPersonRequest;
use App\Domain\Slate\Http\Resources\ProjectPerson;
use App\Domain\Slate\Http\Resources\ProjectPersonResource;
use App\Domain\Slate\Models\PartnerProjectMember;
use App\Domain\Slate\Models\Project;
use App\Domain\Tenancy\Services\Companies;
use App\Support\Api\Attributes\ApiErrors;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Your company's own people on a project another company shares with it (P2-02 half 2, D9,
 * P16 = B): your owners and admins choose which of your members work on it. Names and photos only.
 */
final class PartnerPeopleController extends SlateController
{
    public function __construct(private readonly Companies $companies, private readonly Profiles $profiles) {}

    /**
     * Your people on the shared project, in the order they were added.
     */
    public function index(Project $project): AnonymousResourceCollection
    {
        $this->authorizeFor($project);

        return $this->list($project);
    }

    /**
     * Put one of your active members on the shared project (never an external); they are told.
     */
    #[ApiErrors(ProjectArchived::class)]
    public function store(AddProjectPersonRequest $request, Project $project, ManagePartnerPeople $manage): AnonymousResourceCollection
    {
        $this->authorizeFor($project);
        $manage->add($project, $request->string('membershipId')->toString(), self::actorId($request));

        return $this->list($project);
    }

    /**
     * Take one of your people off the shared project.
     */
    public function destroy(Request $request, Project $project, string $user, ManagePartnerPeople $manage): AnonymousResourceCollection
    {
        $this->authorizeFor($project);
        $manage->remove($project, $user, self::actorId($request));

        return $this->list($project);
    }

    private function authorizeFor(Project $project): void
    {
        if ($project->partnerGrant === null || Gate::denies('view', $project)) {
            throw new NotFoundHttpException;
        }
        Gate::authorize('coproduce', Project::class);
    }

    private function list(Project $project): AnonymousResourceCollection
    {
        $grant = $project->partnerGrant;
        assert($grant !== null);
        /** @var list<string> $ids */
        $ids = PartnerProjectMember::query()->where('partnership_id', $grant->grantId)->orderBy('created_at')->orderBy('id')->pluck('user_id')->all();
        $roles = $this->companies->activeRoles($ids);
        $cards = $this->profiles->cards(array_values(array_filter($ids, fn (string $id) => isset($roles[$id]))));
        $people = [];
        foreach ($ids as $id) {
            if (isset($cards[$id])) {
                $people[] = new ProjectPerson($id, $cards[$id]->displayName, $cards[$id]->photo?->toArray(), false, $grant->partnerCompanyId);
            }
        }

        return ProjectPersonResource::collection($people);
    }
}
