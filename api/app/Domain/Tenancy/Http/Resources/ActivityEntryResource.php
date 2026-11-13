<?php

namespace App\Domain\Tenancy\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One activity row with names resolved now (none is stored). `subject.label` is the member's
 * name, the invitee's email, or the company's name; `properties` are codes.
 *
 * @property-read ActivityEntryView $resource
 */
final class ActivityEntryResource extends JsonResource
{
    /** @return array{id: string, event: string, createdAt: string, actor: array{id: string, name: string}|null, subject: array{type: string, id: string, label: string|null}|null, properties: array<string, mixed>} */
    public function toArray(Request $request): array
    {
        $view = $this->resource;
        $e = $view->entry;

        return [
            'id' => $e->id,
            'event' => $e->event,
            'createdAt' => $e->createdAt->toIso8601String(),
            'actor' => $e->actorId === null || $view->actorName === null ? null : ['id' => $e->actorId, 'name' => $view->actorName],
            'subject' => $e->subjectType === null || $e->subjectId === null ? null : ['type' => $e->subjectType, 'id' => $e->subjectId, 'label' => $view->subjectLabel],
            'properties' => $e->properties,
        ];
    }
}
