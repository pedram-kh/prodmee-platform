<?php

namespace App\Domain\Slate\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A calendar event (CH-010 T4). All-day: `startsOn` and `endsOn` (dates, `endsOn` included; null
 * for one day). Timed: `startsAt` and `endsAt` (UTC instants; the web shows them in the person's
 * time zone, P3). `personal`: no project (seen by its creator and its invitees only, K1).
 *
 * @property-read EventView $resource
 */
final class EventResource extends JsonResource
{
    /** @return array{id: string, title: string, type: string, personal: bool, project: array{id: string, title: string, archived: bool}|null, allDay: bool, startsOn: string|null, endsOn: string|null, startsAt: string|null, endsAt: string|null, invitees: list<array{id: string, name: string, photo: array{sm: string, lg: string}|null}>, createdBy: array{id: string, name: string, photo: array{sm: string, lg: string}|null}|null, createdAt: string, updatedAt: string, can: array{update: bool, delete: bool, invite: bool}} */
    public function toArray(Request $request): array
    {
        $v = $this->resource;
        $e = $v->event;
        $project = $e->project;

        return [
            'id' => $e->id,
            'title' => $e->title,
            'type' => $e->type,
            'personal' => $e->project_id === null,
            'project' => $project === null ? null : ['id' => $project->id, 'title' => $project->title, 'archived' => $project->trashed()],
            'allDay' => $e->all_day,
            'startsOn' => $e->starts_on?->toDateString(),
            'endsOn' => $e->ends_on?->toDateString(),
            'startsAt' => $e->starts_at?->toIso8601ZuluString(),
            'endsAt' => $e->ends_at?->toIso8601ZuluString(),
            'invitees' => $v->invitees,
            'createdBy' => $v->createdBy,
            'createdAt' => $e->created_at->toIso8601ZuluString(),
            'updatedAt' => $e->updated_at->toIso8601ZuluString(),
            'can' => $v->can,
        ];
    }
}
