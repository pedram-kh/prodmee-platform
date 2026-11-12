<?php

namespace App\Domain\Tenancy\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Carbon;

/**
 * The invitation email, in the invitee's account locale (D5, inventory I5).
 */
final class InvitationMail extends Mailable
{
    public function __construct(
        public readonly string $url,
        public readonly string $companyName,
        public readonly string $inviterName,
        public readonly string $role,
        public readonly Carbon $expiresAt,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('invitations.mail.subject', ['inviter' => $this->inviterName, 'company' => $this->companyName]));
    }

    public function content(): Content
    {
        $expires = $this->expiresAt->copy()->locale(app()->getLocale());
        assert($expires instanceof Carbon);

        return new Content(markdown: 'mail.invitation', with: [
            'roleLabel' => __('roles.'.$this->role),
            'expiresOn' => $expires->isoFormat('LL'),
        ]);
    }
}
