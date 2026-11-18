<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Slate\Models\Pitch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A pitch (P2-04, QA12): its project and buyer by name, the status, the last contact date and the
 * next step. Only pitches the person may see are ever built (Sales::pitches).
 *
 * @property-read Pitch $resource
 */
final class PitchResource extends JsonResource
{
    public function __construct(Pitch $pitch, private readonly string $projectTitle, private readonly string $buyerPlatform)
    {
        parent::__construct($pitch);
    }

    /** @return array{id: string, project: array{id: string, title: string}, buyer: array{id: string, platform: string}, status: string, lastContactOn: string|null, nextStep: string|null, statusChangedAt: string|null, createdAt: string, can: array{edit: bool, delete: bool}} */
    public function toArray(Request $request): array
    {
        $p = $this->resource;

        return [
            'id' => $p->id,
            'project' => ['id' => $p->project_id, 'title' => $this->projectTitle],
            'buyer' => ['id' => $p->buyer_id, 'platform' => $this->buyerPlatform],
            'status' => $p->status,
            'lastContactOn' => $p->last_contact_on?->toDateString(),
            'nextStep' => $p->next_step,
            'statusChangedAt' => $p->status_changed_at?->toIso8601ZuluString(),
            'createdAt' => $p->created_at->toIso8601ZuluString(),
            'can' => ['edit' => true, 'delete' => true],
        ];
    }
}
