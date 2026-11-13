<?php

namespace App\Domain\Platform\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One notification type's preference: in the app and by email.
 *
 * @property-read NotificationPreferenceView $resource
 */
final class NotificationPreferenceResource extends JsonResource
{
    /** @return array{type: string, inApp: bool, email: bool} */
    public function toArray(Request $request): array
    {
        return ['type' => $this->resource->type, 'inApp' => $this->resource->inApp, 'email' => $this->resource->email];
    }
}
