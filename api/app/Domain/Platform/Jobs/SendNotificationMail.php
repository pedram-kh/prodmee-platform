<?php

namespace App\Domain\Platform\Jobs;

use App\Domain\Content\Services\ContentGate;
use App\Domain\Identity\Services\Accounts;
use App\Domain\Platform\Mail\NotificationMail;
use App\Domain\Platform\Models\Notification;
use App\Domain\Tenancy\Services\Companies;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;

/**
 * Emails one notification in the recipient's language (P1-05, D6), on the default queue. Names are
 * resolved now, not stored. The mail.outbound gate may stop it; emailed_at is set only when the
 * message was actually sent. Runs in no company (setter S2).
 */
final class SendNotificationMail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @param  array<string, string|int>  $data */
    public function __construct(
        public readonly string $type,
        public readonly string $recipientId,
        public readonly ?string $actorId,
        public readonly ?string $aboutCompanyId,
        public readonly array $data,
        public readonly ?string $notificationId,
    ) {
        $this->onQueue('default');
    }

    public function handle(Accounts $accounts, Companies $companies, ContentGate $content): void
    {
        // CH-012 (H2d): a content notice is not mailed while its side is off (checked when it runs).
        if (! $content->forNotice($this->type, $this->aboutCompanyId)) {
            return;
        }
        $people = $accounts->summaries(array_values(array_filter([$this->recipientId, $this->actorId])));
        $recipient = $people[$this->recipientId] ?? null;
        if ($recipient === null || $recipient->disabled) {
            return;
        }
        $company = $this->aboutCompanyId === null ? null : ($companies->names([$this->aboutCompanyId])[$this->aboutCompanyId] ?? null);
        $actor = $this->actorId === null ? null : ($people[$this->actorId]->name ?? null);

        $sent = Mail::to($recipient->email)->locale($recipient->locale)
            ->send(new NotificationMail($this->type, $actor, $company, is_string($role = $this->data['role'] ?? null) ? $role : null));

        if ($sent !== null && $this->notificationId !== null) {
            Notification::query()->whereKey($this->notificationId)->update(['emailed_at' => now()]);
        }
    }
}
