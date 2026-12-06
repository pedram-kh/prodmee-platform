<?php

namespace App\Domain\Identity\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/**
 * P4 (Clearance Q3): the sign-up email. With a code for an email that has no account; without one
 * ("you already have an account") for an email that has. The code is never in the subject.
 */
final class SignupMail extends Mailable
{
    public function __construct(public readonly ?string $code, public readonly int $ttlMinutes) {}

    /** Exempt from mail.outbound like the sign-in code (C2); removed before the message leaves. */
    public function headers(): Headers
    {
        return new Headers(text: ['X-Prodmee-Mail' => 'signup']);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __($this->code === null ? 'auth.signup_mail.subject_existing' : 'auth.signup_mail.subject'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.signup');
    }
}
