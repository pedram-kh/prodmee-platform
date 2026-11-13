<?php

namespace App\Domain\Platform\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** One notification as an email (P1-05, D6): subject and line from lang/<locale>/notifications.php. */
final class NotificationMail extends Mailable
{
    public function __construct(
        public readonly string $type,
        public readonly ?string $actorName,
        public readonly ?string $companyName,
        public readonly ?string $role,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('notifications.mail.'.$this->type.'.subject', $this->replacements()));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.notification', with: [
            'line' => __('notifications.mail.'.$this->type.'.line', $this->replacements()),
            'url' => rtrim(is_string($web = config('app.web_url')) ? $web : '', '/').'/notifications',
        ]);
    }

    /** @return array<string, string> */
    private function replacements(): array
    {
        return [
            'actor' => $this->actorName ?? '',
            'company' => $this->companyName ?? '',
            'role' => $this->role === null ? '' : __('roles.'.$this->role),
        ];
    }
}
