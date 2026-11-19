<?php

namespace App\Domain\Slate\Http\Controllers;

use App\Domain\Slate\Actions\ManageShortlist;
use App\Domain\Slate\Actions\PartnerWrite;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Http\Requests\TalentCandidateRequest;
use App\Domain\Slate\Http\Requests\TalentCandidateUpdateRequest;
use App\Domain\Slate\Http\Resources\TalentCandidateResource;
use App\Domain\Slate\Http\Resources\TalentCandidateView;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\TalentCandidate;
use App\Domain\Slate\Services\PartnerAccess;
use App\Domain\Slate\Services\ProjectAccess;
use App\Support\Api\Attributes\ApiErrors;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A project's talent shortlist (P2-05, QB1 = B, QB12 = B, DB-11 = B): the company and its partners
 * read it (an external: 404); anyone internal on the project and a partner with edit write it (a
 * partner through setter S7, and removes only what its own people added).
 */
final class ShortlistController extends SlateController
{
    public function __construct(
        private readonly ManageShortlist $manage,
        private readonly ProjectAccess $access,
        private readonly PartnerAccess $partners,
        private readonly PartnerWrite $writes,
    ) {}

    /** The names by category (director, cast, producer), each in the order added. */
    public function index(Request $request, Project $project): AnonymousResourceCollection
    {
        $this->readable($project);
        $rows = $this->partners->rows($project, TalentCandidate::class)
            ->orderByRaw("array_position(array['director', 'cast', 'producer']::varchar[], category)")
            ->orderBy('position')->orderBy('id')->get();

        return TalentCandidateResource::collection($rows->map(fn (TalentCandidate $c) => $this->view($request, $project, $c)));
    }

    #[ApiErrors(ProjectArchived::class)]
    public function store(TalentCandidateRequest $request, Project $project): JsonResponse
    {
        $this->readable($project);
        Gate::authorize('editShortlist', $project);
        /** @var array{category: string, name: string, role?: string|null, note?: string|null, status?: string} $fields */
        $fields = $request->validated();
        $candidate = $this->writes->run($project, fn () => $this->manage->add($project, $fields, self::actorId($request)));

        return (new TalentCandidateResource($this->view($request, $project, $candidate)))->response()->setStatusCode(201);
    }

    #[ApiErrors(ProjectArchived::class)]
    public function update(TalentCandidateUpdateRequest $request, Project $project, string $candidate): TalentCandidateResource
    {
        $this->readable($project);
        Gate::authorize('editShortlist', $project);
        $found = $this->find($project, $candidate);
        /** @var array{name?: string, role?: string|null, note?: string|null, status?: string} $fields */
        $fields = $request->validated();
        $this->writes->run($project, fn () => $this->manage->update($project, $found, $fields, self::actorId($request)));

        return new TalentCandidateResource($this->view($request, $project, $found->refresh()));
    }

    /** Remove a name (kept, hidden). A partner removes only the names its own people added. */
    #[ApiErrors(ProjectArchived::class)]
    public function destroy(Request $request, Project $project, string $candidate): Response
    {
        $this->readable($project);
        Gate::authorize('editShortlist', $project);
        $found = $this->find($project, $candidate);
        if (! $this->removable($project, $found)) {
            throw new AuthorizationException;
        }
        $this->writes->run($project, fn () => $this->manage->remove($project, $found, self::actorId($request)));

        return response()->noContent();
    }

    private function readable(Project $project): void
    {
        if (! ProjectAccess::seesShortlist($this->access->audience($project))) {
            throw new NotFoundHttpException;
        }
    }

    private function find(Project $project, string $id): TalentCandidate
    {
        $found = $this->partners->rows($project, TalentCandidate::class)->whereKey($id)->first();

        return $found instanceof TalentCandidate ? $found : throw new NotFoundHttpException;
    }

    private function removable(Project $project, TalentCandidate $candidate): bool
    {
        $grant = $project->partnerGrant;

        return $grant === null || $candidate->added_as_company_id === $grant->partnerCompanyId;
    }

    private function view(Request $request, Project $project, TalentCandidate $candidate): TalentCandidateView
    {
        $edit = ! $project->trashed() && Gate::forUser(self::user($request))->allows('editShortlist', $project);

        return new TalentCandidateView($candidate, $edit, $edit && $this->removable($project, $candidate));
    }
}
