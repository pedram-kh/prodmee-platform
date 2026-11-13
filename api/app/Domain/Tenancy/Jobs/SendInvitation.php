<?php

namespace App\Domain\Tenancy\Jobs;

use App\Domain\Identity\Services\Accounts;
use App\Domain\Tenancy\Mail\InvitationMail;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Invitation;
use App\Support\Tenancy\RunsInCompany;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Generates the invitation's link token and mails it (D5, plan T3). Runs in the invitation's
 * company, which it carries explicitly (D3). The payload holds two ids only: the plain token
 * exists only here and in the email; the database keeps its SHA-256.
 */
final class SendInvitation implements RunsInCompany, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct(public readonly string $company, public readonly string $invitationId)
    {
        $this->onQueue('default');
    }

    public function companyId(): string
    {
        return $this->company;
    }

    public function handle(Accounts $accounts): void
    {
        $invitation = Invitation::query()->find($this->invitationId);
        if (! $invitation instanceof Invitation || ! $invitation->isLive() || $invitation->isExpired()) {
            Log::info('company.invitation.mail.skipped', ['invitation_id' => $this->invitationId, 'reason' => 'not_live']);

            return;
        }

        $account = $accounts->find($invitation->email);
        if ($account === null || $account->disabled) {
            Log::info('company.invitation.mail.skipped', ['invitation_id' => $invitation->id, 'reason' => 'account_disabled']);

            return;
        }

        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $invitation->token_hash = Invitation::hashToken($token);
        $invitation->last_sent_at = now();
        $invitation->send_count++;
        $invitation->save();

        $company = Company::query()->findOrFail($invitation->company_id);
        $inviter = $invitation->invited_by === null ? null : $accounts->findById($invitation->invited_by);

        Mail::to($invitation->email)->locale($account->locale)->send(new InvitationMail(
            url: config()->string('app.web_url').'/invitations/accept?token='.$token,
            companyName: $company->name,
            inviterName: $inviter->name ?? $company->name,
            role: $invitation->role->value,
            expiresAt: $invitation->expires_at,
        ));

        Log::info('company.invitation.sent', ['company_id' => $invitation->company_id, 'invitation_id' => $invitation->id, 'send_count' => $invitation->send_count]);
    }
}
