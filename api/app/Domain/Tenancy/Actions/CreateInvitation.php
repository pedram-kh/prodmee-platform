<?php

namespace App\Domain\Tenancy\Actions;

use App\Domain\Identity\Services\Accounts;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Exceptions\AlreadyMember;
use App\Domain\Tenancy\Exceptions\InvitationPending;
use App\Domain\Tenancy\Exceptions\MemberDisabled;
use App\Domain\Tenancy\Jobs\SendInvitation;
use App\Domain\Tenancy\Models\CompanySettings;
use App\Domain\Tenancy\Models\Invitation;
use App\Domain\Tenancy\Models\Membership;
use App\Support\Security\Hmac;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Invite someone by email into the current company (D5). The answer is the same whether or not
 * the email already has an account (inventory I5): a new account is created as `invited`, an
 * existing one is used unchanged, and the response never carries account details.
 */
final class CreateInvitation
{
    public function __construct(
        private readonly CurrentCompany $current,
        private readonly Accounts $accounts,
        private readonly InvitationLimits $limits,
    ) {}

    public function __invoke(string $email, string $name, CompanyRole $role, string $actorId): Invitation
    {
        $companyId = $this->current->require();
        $existing = $this->accounts->find($email);

        if ($existing !== null) {
            $membership = Membership::query()->where('user_id', $existing->id)->first();
            if ($membership?->status === MembershipStatus::Active) {
                throw new AlreadyMember;
            }
            if ($membership !== null) {
                throw new MemberDisabled;
            }
        }
        if (Invitation::query()->where('email', mb_strtolower($email))->whereNull('accepted_at')->whereNull('revoked_at')->exists()) {
            throw new InvitationPending;
        }
        $this->limits->ensureCompanyMaySend($companyId);

        $invitation = DB::transaction(function () use ($email, $name, $role, $actorId): Invitation {
            $locale = CompanySettings::query()->value('default_locale');
            $this->accounts->findOrInvite($email, $name, is_string($locale) ? $locale : 'en');

            try {
                $invitation = Invitation::query()->create([
                    'email' => mb_strtolower(trim($email)),
                    'role' => $role,
                    'invited_by' => $actorId,
                    'expires_at' => now()->addDays(Invitation::TTL_DAYS),
                ]);
                app(Activity::class)->company(ActivityEvent::InvitationCreated, $actorId, 'invitation', $invitation->id, ['role' => $role->value]);

                return $invitation;
            } catch (UniqueConstraintViolationException) {
                // Another admin invited the same email at the same moment (one live invitation).
                throw new InvitationPending;
            }
        });

        $this->limits->countSend($companyId);
        SendInvitation::dispatch($companyId, $invitation->id)->afterCommit();

        Log::info('company.invitation.created', [
            'company_id' => $companyId,
            'invitation_id' => $invitation->id,
            'actor_id' => $actorId,
            'role' => $role->value,
            'email_hmac' => Hmac::email($invitation->email),
        ]);

        return $invitation;
    }
}
