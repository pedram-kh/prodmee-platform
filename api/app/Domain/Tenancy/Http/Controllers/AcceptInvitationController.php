<?php

namespace App\Domain\Tenancy\Http\Controllers;

use App\Domain\Tenancy\Actions\AcceptInvitation;
use App\Domain\Tenancy\Exceptions\InvitationEmailMismatch;
use App\Domain\Tenancy\Exceptions\InvitationNotFound;
use App\Domain\Tenancy\Exceptions\MemberDisabled;
use App\Domain\Tenancy\Http\Requests\InvitationTokenRequest;
use App\Http\Controllers\Controller;
use App\Support\Api\Attributes\ApiErrors;
use Illuminate\Http\JsonResponse;

/**
 * Reading and accepting an invitation by its link token (allowlist X11). No X-Company: the
 * invitee is not a member yet. The signed-in account must have the invited email.
 */
final class AcceptInvitationController extends Controller
{
    /**
     * Show what an invitation offers before accepting it.
     */
    #[ApiErrors(InvitationNotFound::class, InvitationEmailMismatch::class)]
    public function lookup(InvitationTokenRequest $request, AcceptInvitation $accept): JsonResponse
    {
        $found = $accept->lookup($request->token(), $this->userId($request));

        return response()->json([
            'data' => [
                'company' => ['id' => $found['company']->id, 'name' => $found['company']->name],
                'role' => $found['invitation']->role->value,
                'invitedBy' => ['name' => $found['inviter']->name ?? ''],
                'expiresAt' => $found['invitation']->expires_at->toIso8601ZuluString(),
            ],
        ]);
    }

    /**
     * Accept the invitation and join the company with the invited role.
     */
    #[ApiErrors(InvitationNotFound::class, InvitationEmailMismatch::class, MemberDisabled::class)]
    public function accept(InvitationTokenRequest $request, AcceptInvitation $accept): JsonResponse
    {
        $accepted = $accept->accept($request->token(), $this->userId($request));

        return response()->json([
            'data' => [
                'company' => ['id' => $accepted['company']->id, 'name' => $accepted['company']->name],
                'role' => $accepted['membership']->role->value,
            ],
        ]);
    }

    private function userId(InvitationTokenRequest $request): string
    {
        $id = $request->user()?->getAuthIdentifier();
        assert(is_string($id));

        return $id;
    }
}
