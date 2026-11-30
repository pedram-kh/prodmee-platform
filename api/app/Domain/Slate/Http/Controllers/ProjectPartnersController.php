<?php

namespace App\Domain\Slate\Http\Controllers;

use App\Domain\Slate\Actions\ManagePartnerships;
use App\Domain\Slate\Exceptions\CodeNotRecognised;
use App\Domain\Slate\Exceptions\PartnerAlreadyOn;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Http\Requests\InvitePartnerRequest;
use App\Domain\Slate\Http\Requests\PartnerAccessRequest;
use App\Domain\Slate\Http\Resources\PartnershipResource;
use App\Domain\Slate\Http\Resources\PartnershipView;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectCompany;
use App\Domain\Tenancy\Services\Companies;
use App\Support\Api\Attributes\ApiErrors;
use App\Support\Api\RateLimited;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * The companies co-producing a project, as its owner company sees them (P2-02 half 2, D7, D8):
 * owners and admins invite by code, change the access and remove. A pending or declined invitation
 * does not name the company (P6 = A).
 */
final class ProjectPartnersController extends SlateController
{
    public function __construct(private readonly Companies $companies) {}

    /**
     * The project's partnerships, newest first (open ones first).
     */
    public function index(Project $project): AnonymousResourceCollection
    {
        Gate::authorize('managePartners', $project);

        return $this->list($project);
    }

    /**
     * Invite a company by its partner code with read or edit access. An unknown code is 422
     * code_not_recognised and creates nothing; 10 attempts an hour per company.
     */
    #[ApiErrors(CodeNotRecognised::class, PartnerAlreadyOn::class, ProjectArchived::class, RateLimited::class)]
    public function store(InvitePartnerRequest $request, Project $project, ManagePartnerships $manage): JsonResponse
    {
        Gate::authorize('managePartners', $project);
        $manage->invite($project, $request->string('code')->toString(), $request->string('access')->toString(), self::actorId($request), $request->boolean('setCoproduction'));

        return $this->list($project)->response()->setStatusCode(201);
    }

    /**
     * Change a partner's access (read or edit).
     */
    public function update(PartnerAccessRequest $request, Project $project, string $partnership, ManagePartnerships $manage): AnonymousResourceCollection
    {
        Gate::authorize('managePartners', $project);
        $manage->changeAccess($project, $partnership, $request->string('access')->toString(), self::actorId($request));

        return $this->list($project);
    }

    /**
     * Remove a partner, or withdraw a pending invitation. Its access ends at once.
     */
    public function destroy(Request $request, Project $project, string $partnership, ManagePartnerships $manage): AnonymousResourceCollection
    {
        Gate::authorize('managePartners', $project);
        $manage->remove($project, $partnership, self::actorId($request));

        return $this->list($project);
    }

    private function list(Project $project): AnonymousResourceCollection
    {
        $rows = ProjectCompany::query()->where('project_id', $project->id)
            ->orderByRaw("case when status in ('invited', 'active') then 0 else 1 end")
            ->orderByDesc('created_at')->orderByDesc('id')->get()->all();
        $named = array_values(array_unique(array_map(fn (ProjectCompany $r) => $r->partner_company_id, array_filter($rows, fn (ProjectCompany $r) => self::named($r)))));
        $names = $this->companies->names($named);

        return PartnershipResource::collection(array_map(
            fn (ProjectCompany $r) => new PartnershipView($r, self::named($r) ? ($names[$r->partner_company_id] ?? null) : null),
            $rows,
        ));
    }

    /** P6 = A: named once accepted (active, or removed after it was active). */
    private static function named(ProjectCompany $row): bool
    {
        return $row->status === 'active' || ($row->status === 'removed' && $row->decided_at !== null);
    }
}
