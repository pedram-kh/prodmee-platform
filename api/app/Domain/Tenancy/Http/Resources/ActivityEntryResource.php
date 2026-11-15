<?php

namespace App\Domain\Tenancy\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One activity row with names resolved now (none is stored). `subject.label` is the member's
 * name, the invitee's email, or the company's name; `properties` are codes. `person` is the person
 * a row is about when that is not its subject (a project's person added or removed, P2-02 walk F3),
 * named even after they left the company; null otherwise.
 *
 * @property-read ActivityEntryView $resource
 */
final class ActivityEntryResource extends JsonResource
{
    /** @return array{id: string, event: string, createdAt: string, actor: array{id: string, name: string}|null, subject: array{type: string, id: string, label: string|null}|null, person: array{id: string, name: string|null}|null, properties: array<string, mixed>} */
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
            'person' => $this->person($view),
            'properties' => $e->properties,
        ];
    }

    /**
     * The person a row is about (P2-02 walk F3), or null.
     *
     * @return array{id: string, name: string|null}|null
     */
    private function person(ActivityEntryView $view): ?array
    {
        if ($view->personId === null) {
            return null;
        }

        return ['id' => $view->personId, 'name' => $view->personName];
    }
}
