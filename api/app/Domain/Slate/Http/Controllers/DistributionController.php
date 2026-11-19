<?php

namespace App\Domain\Slate\Http\Controllers;

use App\Domain\Slate\Actions\ManageDistribution;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Http\Requests\DistributionContactRequest;
use App\Domain\Slate\Http\Resources\DistributionContactResource;
use App\Domain\Slate\Http\Resources\NotifyDraftResource;
use App\Domain\Slate\Http\Resources\NotifyDraftView;
use App\Domain\Slate\Models\DistributionContact;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Services\ProjectAccess;
use App\Support\Api\Attributes\ApiErrors;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A project's distribution list and notify (P2-05, DB-5, DB-7 = A, DB-8 = A): the owner company's
 * internal people on the project only. A partner or an external is told nothing (404). The addresses
 * for a draft are returned only to them, capped at 100; nothing is ever sent by Prodmee.
 */
final class DistributionController extends SlateController
{
    public function __construct(private readonly ManageDistribution $manage, private readonly ProjectAccess $access) {}

    /** The contacts, by group then name. */
    public function index(Project $project): AnonymousResourceCollection
    {
        $this->allowed($project);

        return DistributionContactResource::collection(DistributionContact::query()->where('project_id', $project->id)
            ->orderByRaw("array_position(array['cast', 'crew', 'other']::varchar[], audience_group)")
            ->orderByRaw('lower(name)')->orderBy('id')->get());
    }

    /** Add a contact; an email already on the list (ignoring case) is 422. */
    #[ApiErrors(ProjectArchived::class)]
    public function store(DistributionContactRequest $request, Project $project): JsonResponse
    {
        $this->allowed($project);
        /** @var array{name: string, email?: string|null, group: string} $fields */
        $fields = $request->validated();

        return (new DistributionContactResource($this->manage->add($project, $fields, self::actorId($request))))->response()->setStatusCode(201);
    }

    #[ApiErrors(ProjectArchived::class)]
    public function update(DistributionContactRequest $request, Project $project, string $contact): DistributionContactResource
    {
        $this->allowed($project);
        $found = $this->find($project, $contact);
        /** @var array{name?: string, email?: string|null, group?: string} $fields */
        $fields = $request->validated();
        $this->manage->update($project, $found, $fields, self::actorId($request));

        return new DistributionContactResource($found->refresh());
    }

    #[ApiErrors(ProjectArchived::class)]
    public function destroy(Request $request, Project $project, string $contact): Response
    {
        $this->allowed($project);
        $this->manage->remove($project, $this->find($project, $contact), self::actorId($request));

        return response()->noContent();
    }

    /** The addresses of a group (cast, crew, other or all) for a mail draft; at most 100. */
    public function addresses(Request $request, Project $project): NotifyDraftResource
    {
        $this->allowed($project);
        $request->validate(['group' => ['required', 'string', 'in:cast,crew,other,all']]);
        $draft = $this->manage->addresses($project, $request->string('group')->toString(), self::actorId($request));

        return new NotifyDraftResource(new NotifyDraftView($draft['addresses'], $draft['total'], $draft['capped']));
    }

    /** DB-7 = A: the owner company's internal people on the project; anyone else 404. */
    private function allowed(Project $project): void
    {
        if (! ProjectAccess::seesDistribution($this->access->audience($project)) || Gate::denies('manageDistribution', $project)) {
            throw new NotFoundHttpException;
        }
    }

    private function find(Project $project, string $id): DistributionContact
    {
        $found = DistributionContact::query()->where('project_id', $project->id)->whereKey($id)->first();

        return $found instanceof DistributionContact ? $found : throw new NotFoundHttpException;
    }
}
