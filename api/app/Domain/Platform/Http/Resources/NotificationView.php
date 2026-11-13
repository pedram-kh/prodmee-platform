<?php

namespace App\Domain\Platform\Http\Resources;

use App\Domain\Platform\Models\Notification;

/** A notification with the names resolved for display. */
final readonly class NotificationView
{
    public function __construct(public Notification $notification, public ?string $actorName, public ?string $companyName) {}
}
