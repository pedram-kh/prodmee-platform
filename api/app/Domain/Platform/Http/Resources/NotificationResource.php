<?php

namespace App\Domain\Platform\Http\Resources;

use App\Domain\Platform\Models\Notification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One notification. `actor` and `company` are resolved now (names are never stored); `data` holds
 * codes only (for example `role`).
 *
 * @property-read NotificationView $resource
 */
final class NotificationResource extends JsonResource
{
    /** @return array{id: string, type: string, read: bool, createdAt: string, actor: array{id: string, name: string}|null, company: array{id: string, name: string}|null, data: array<string, mixed>} */
    public function toArray(Request $request): array
    {
        $view = $this->resource;
        $n = $view->notification;

        return [
            'id' => $n->id,
            'type' => $n->type,
            'read' => $n->read_at !== null,
            'createdAt' => $n->created_at->toIso8601String(),
            'actor' => $n->actor_id === null || $view->actorName === null ? null : ['id' => $n->actor_id, 'name' => $view->actorName],
            'company' => $n->about_company_id === null || $view->companyName === null ? null : ['id' => $n->about_company_id, 'name' => $view->companyName],
            'data' => $n->data,
        ];
    }
}
