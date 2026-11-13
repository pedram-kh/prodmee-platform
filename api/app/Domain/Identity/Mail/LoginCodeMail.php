<?php

namespace App\Domain\Identity\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/**
 * The sign-in code email, in the recipient's locale (P1-01, D9). The code is never in the
 * subject (P8 = A): subjects show on lock screens and are often logged.
 */
final class LoginCodeMail extends Mailable
{
    public function __construct(public readonly string $code, public readonly int $ttlMinutes) {}

    /**
     * Marks this mail as a sign-in code, exempt from mail.outbound (P1-05, C2). Set only here, in
     * code; OutboundMailGate removes it before the message leaves the server.
     */
    public function headers(): Headers
    {
        return new Headers(text: ['X-Prodmee-Mail' => 'login-code']);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('auth.mail.subject'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.login-code');
    }
}
