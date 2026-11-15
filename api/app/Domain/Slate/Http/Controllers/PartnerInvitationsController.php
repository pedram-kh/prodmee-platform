<?php

namespace App\Domain\Slate\Http\Controllers;

use App\Domain\Identity\Services\Accounts;
use App\Domain\Slate\Actions\ManagePartnerships;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Http\Resources\PartnerInvitationResource;
use App\Domain\Slate\Http\Resources\PartnerInvitationView;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Services\PartnerAccess;
use App\Domain\Tenancy\Services\Companies;
use App\Support\Api\Attributes\ApiErrors;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The co-production invitations the current company received, and leaving a co-production (P2-02
 * half 2, D7 amendment b, C9): its owners and admins only.
 */
final class PartnerInvitationsController extends SlateController
{
    public function __construct(private readonly PartnerAccess $partners) {}

    /**
     * Pending invitations: the inviting company, the project's title, who invited, the access offered
     * and when. Nothing else of the project before you accept.
     */
    public function index(Accounts $accounts, Companies $companies): AnonymousResourceCollection
    {
        Gate::authorize('coproduce', Project::class);

        return PartnerInvitationResource::collection($this->views($accounts, $companies));
    }

    /**
     * Accept: the project appears on your board with the inviting company's name. An archived
     * project can be accepted once it is restored (409 project_archived).
     */
    #[ApiErrors(ProjectArchived::class)]
    public function accept(Request $request, string $invitation, ManagePartnerships $manage, Accounts $accounts, Companies $companies): AnonymousResourceCollection
    {
        Gate::authorize('coproduce', Project::class);
        $manage->accept($invitation, self::actorId($request));

        return PartnerInvitationResource::collection($this->views($accounts, $companies));
    }

    /**
     * Decline: nothing is shared; the inviting company sees "Declined" without your name.
     */
    public function decline(Request $request, string $invitation, ManagePartnerships $manage, Accounts $accounts, Companies $companies): AnonymousResourceCollection
    {
        Gate::authorize('coproduce', Project::class);
        $manage->decline($invitation, self::actorId($request));

        return PartnerInvitationResource::collection($this->views($accounts, $companies));
    }

    /**
     * Leave a co-production: your company stops seeing the project at once.
     */
    public function leave(Request $request, string $partnership, ManagePartnerships $manage): Response
    {
        Gate::authorize('coproduce', Project::class);
        $grant = null;
        foreach ($this->partners->grants() as $g) {
            if ($g->grantId === strtolower($partnership)) {
                $grant = $g;
            }
        }
        $manage->leave($grant ?? throw new NotFoundHttpException, self::actorId($request));

        return response()->noContent();
    }

    /** @return list<PartnerInvitationView> */
    private function views(Accounts $accounts, Companies $companies): array
    {
        $pending = $this->partners->pendingInvitations();
        $names = $companies->names(array_values(array_unique(array_map(fn (array $i) => $i['ownerCompanyId'], $pending))));
        $people = $accounts->summaries(array_values(array_unique(array_filter(array_map(fn (array $i) => $i['invitedBy'], $pending), 'is_string'))));

        return array_map(fn (array $i) => new PartnerInvitationView(
            $i['id'],
            ['id' => $i['ownerCompanyId'], 'name' => $names[$i['ownerCompanyId']] ?? ''],
            $i['projectTitle'],
            $i['invitedBy'] !== null && isset($people[$i['invitedBy']]) ? ['id' => $i['invitedBy'], 'name' => $people[$i['invitedBy']]->name] : null,
            $i['access'],
            $i['invitedAt'],
        ), $pending);
    }
}
