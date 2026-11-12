<?php

namespace App\Domain\Tenancy\Http\Controllers;

use App\Domain\Identity\Services\Accounts;
use App\Domain\Tenancy\Actions\CreateInvitation;
use App\Domain\Tenancy\Actions\InviterAuthority;
use App\Domain\Tenancy\Actions\ResendInvitation;
use App\Domain\Tenancy\Actions\RevokeInvitation;
use App\Domain\Tenancy\Exceptions\AlreadyMember;
use App\Domain\Tenancy\Exceptions\InvitationClosed;
use App\Domain\Tenancy\Exceptions\InvitationPending;
use App\Domain\Tenancy\Exceptions\MemberDisabled;
use App\Domain\Tenancy\Http\Requests\CreateInvitationRequest;
use App\Domain\Tenancy\Http\Requests\ListRequest;
use App\Domain\Tenancy\Http\Resources\InvitationResource;
use App\Domain\Tenancy\Http\Resources\InvitationView;
use App\Domain\Tenancy\Models\Invitation;
use App\Http\Controllers\Controller;
use App\Support\Api\Attributes\ApiErrors;
use App\Support\Api\RateLimited;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Invitations of the company named in X-Company (owners and admins; owner invitations by owners).
 */
final class InvitationsController extends Controller
{
    public function __construct(private readonly Accounts $accounts, private readonly InviterAuthority $authority) {}

    /**
     * Live invitations (not accepted, not revoked), oldest first. Expired ones are flagged.
     */
    public function index(ListRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Invitation::class);

        $page = Invitation::query()->whereNull('accepted_at')->whereNull('revoked_at')
            ->orderBy('created_at')->orderBy('id')->cursorPaginate($request->limit());
        $invitations = array_values($page->items());
        $allowed = $this->authority->allowedFor($invitations);
        $inviters = $this->accounts->summaries(array_values(array_filter(array_map(fn (Invitation $i) => $i->invited_by, $invitations))));
        $views = array_map(
            fn (Invitation $i) => new InvitationView($i, $i->invited_by === null ? null : ($inviters[$i->invited_by] ?? null), $allowed[$i->id]),
            $invitations,
        );

        return InvitationResource::collection($views)->additional(['meta' => ['nextCursor' => $page->nextCursor()?->encode()]]);
    }

    /**
     * Invite someone by email. The answer is the same whether or not the email has an account.
     */
    #[ApiErrors(AlreadyMember::class, MemberDisabled::class, InvitationPending::class, RateLimited::class)]
    public function store(CreateInvitationRequest $request, CreateInvitation $create): JsonResponse
    {
        Gate::authorize('create', [Invitation::class, $request->role()]);

        $invitation = $create($request->email(), $request->name(), $request->role(), $this->actorId($request));

        return $this->resource($invitation)->response()->setStatusCode(201);
    }

    /**
     * Send the invitation again: a new link (the old one stops working), 14 more days, and you
     * become the inviter.
     */
    #[ApiErrors(InvitationClosed::class, RateLimited::class)]
    public function resend(Request $request, Invitation $invitation, ResendInvitation $resend): InvitationResource
    {
        Gate::authorize('resend', $invitation);

        return $this->resource($resend($invitation, $this->actorId($request)));
    }

    /**
     * Revoke the invitation; its link stops working.
     */
    #[ApiErrors(InvitationClosed::class)]
    public function revoke(Request $request, Invitation $invitation, RevokeInvitation $revoke): InvitationResource
    {
        Gate::authorize('revoke', $invitation);

        return $this->resource($revoke($invitation, $this->actorId($request)));
    }

    private function resource(Invitation $invitation): InvitationResource
    {
        $inviter = $invitation->invited_by === null ? null : $this->accounts->findById($invitation->invited_by);

        return new InvitationResource(new InvitationView($invitation, $inviter, $this->authority->allows($invitation)));
    }

    private function actorId(Request $request): string
    {
        $id = $request->user()?->getAuthIdentifier();
        assert(is_string($id));

        return $id;
    }
}
