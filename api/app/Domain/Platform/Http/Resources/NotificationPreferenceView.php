<?php

namespace App\Domain\Platform\Http\Resources;

/** A notification type's preference, defaults merged. */
final readonly class NotificationPreferenceView
{
    public function __construct(public string $type, public bool $inApp, public bool $email) {}
}
