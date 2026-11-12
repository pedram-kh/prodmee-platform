<?php

namespace App\Domain\Identity\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The sign-in code email, in the recipient's locale (P1-01, D9). The code is never in the
 * subject (P8 = A): subjects show on lock screens and are often logged.
 */
final class LoginCodeMail extends Mailable
{
    public function __construct(public readonly string $code, public readonly int $ttlMinutes) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('auth.mail.subject'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.login-code');
    }
}
