<?php

namespace App\Domain\Tenancy\Actions;

use App\Domain\Tenancy\Models\Invitation;
use App\Support\Tenancy\CompanyScope;

/**
 * Allowlist row X11 (tenancy.md): finds one invitation by its link token, in any company, because
 * the invitee is not a member yet and has no company to send. Only the token's SHA-256 is compared;
 * a malformed token never reaches the database. Nothing else may bypass the scope here.
 */
final class FindInvitationByToken
{
    public function find(string $token): ?Invitation
    {
        // 32 random bytes as unpadded base64url = 43 characters.
        if (preg_match('/^[A-Za-z0-9_-]{43}$/', $token) !== 1) {
            return null;
        }

        return Invitation::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->where('token_hash', Invitation::hashToken($token))
            ->first();
    }
}
