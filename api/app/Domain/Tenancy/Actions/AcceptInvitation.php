<?php

namespace App\Domain\Tenancy\Actions;

use App\Domain\Identity\Services\AccountRef;
use App\Domain\Identity\Services\Accounts;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Platform\Services\Notifications;
use App\Domain\Platform\Services\NotificationType;
use App\Domain\Tenancy\Enums\CompanyStatus;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Exceptions\InvitationEmailMismatch;
use App\Domain\Tenancy\Exceptions\InvitationNotFound;
use App\Domain\Tenancy\Exceptions\MemberDisabled;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Invitation;
use App\Domain\Tenancy\Models\Membership;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Look up and accept an invitation by its link token (D5; allowlist X11, setter S4).
 *
 * One answer, invitation_not_found, for an unknown, expired, accepted or revoked token, a
 * suspended company, and an inviter who may no longer grant the role (ruling C1); the real reason
 * is logged. A live invitation for another email answers invitation_email_mismatch. Everything
 * after the token lookup runs inside the invitation's company.
 */
final class AcceptInvitation
{
    public function __construct(
        private readonly FindInvitationByToken $finder,
        private readonly CurrentCompany $current,
        private readonly Accounts $accounts,
        private readonly InviterAuthority $authority,
    ) {}

    /**
     * @return array{invitation: Invitation, company: Company, inviter: AccountRef|null}
     */
    public function lookup(string $token, string $userId): array
    {
        $invitation = $this->validInvitationFor($token, $userId);

        return $this->current->runAs($invitation->company_id, function () use ($invitation): array {
            $company = $this->checkCompanyAndInviter($invitation);

            return [
                'invitation' => $invitation,
                'company' => $company,
                'inviter' => $invitation->invited_by === null ? null : $this->accounts->findById($invitation->invited_by),
            ];
        });
    }

    /**
     * @return array{company: Company, membership: Membership}
     */
    public function accept(string $token, string $userId): array
    {
        $invitation = $this->validInvitationFor($token, $userId);

        return $this->current->runAs($invitation->company_id, fn (): array => DB::transaction(function () use ($invitation, $userId): array {
            $company = $this->checkCompanyAndInviter($invitation);

            // Single use, enforced by the database update itself (the P1-01 F1 lesson).
            $claimed = Invitation::query()
                ->whereKey($invitation->id)
                ->whereNull('accepted_at')
                ->whereNull('revoked_at')
                ->where('expires_at', '>', now())
                ->update(['accepted_at' => now()]);
            if ($claimed !== 1) {
                $this->notFound('already_used', $invitation);
            }

            $membership = Membership::query()->where('user_id', $userId)->lockForUpdate()->first();
            if ($membership === null) {
                $membership = Membership::query()->create([
                    'user_id' => $userId,
                    'role' => $invitation->role,
                    'status' => MembershipStatus::Active,
                ]);
            } elseif ($membership->status !== MembershipStatus::Active) {
                Log::info('company.invitation.accept_refused', ['invitation_id' => $invitation->id, 'reason' => 'member_disabled']);

                throw new MemberDisabled;
            }

            app(Activity::class)->company(ActivityEvent::InvitationAccepted, $userId, 'invitation', $invitation->id, ['role' => $invitation->role->value]);
            if ($invitation->invited_by !== null) {
                app(Notifications::class)->notify(NotificationType::InvitationAccepted, $invitation->invited_by, $userId, $invitation->company_id, ['role' => $invitation->role->value]);
            }
            Log::info('company.invitation.accepted', [
                'company_id' => $invitation->company_id,
                'invitation_id' => $invitation->id,
                'user_id' => $userId,
                'membership_id' => $membership->id,
                'new_member' => $membership->wasRecentlyCreated,
            ]);

            return ['company' => $company, 'membership' => $membership];
        }));
    }

    private function validInvitationFor(string $token, string $userId): Invitation
    {
        $invitation = $this->finder->find($token);
        if ($invitation === null) {
            $this->notFound('unknown_token', null);
        }
        if ($invitation->accepted_at !== null) {
            $this->notFound('accepted', $invitation);
        }
        if ($invitation->revoked_at !== null) {
            $this->notFound('revoked', $invitation);
        }
        if ($invitation->isExpired()) {
            $this->notFound('expired', $invitation);
        }

        $account = $this->accounts->findById($userId);
        if ($account === null || $account->email !== $invitation->email) {
            Log::info('company.invitation.accept_refused', ['invitation_id' => $invitation->id, 'reason' => 'email_mismatch', 'user_id' => $userId]);

            throw new InvitationEmailMismatch;
        }

        return $invitation;
    }

    /** Inside the invitation's company: the company is active, and the inviter may still grant the role (C1). */
    private function checkCompanyAndInviter(Invitation $invitation): Company
    {
        $company = Company::query()->findOrFail($invitation->company_id);
        if ($company->status !== CompanyStatus::Active) {
            $this->notFound('company_suspended', $invitation);
        }
        if (! $this->authority->allows($invitation)) {
            $this->notFound('inviter_not_allowed', $invitation);
        }

        return $company;
    }

    private function notFound(string $reason, ?Invitation $invitation): never
    {
        Log::info('company.invitation.accept_refused', ['invitation_id' => $invitation?->id, 'reason' => $reason]);

        throw new InvitationNotFound($reason);
    }
}
