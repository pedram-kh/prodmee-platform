<?php

namespace App\Domain\Content\Http\Resources;

use App\Domain\Content\Models\WriterProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The signed-in person's writer persona (P4).
 *
 * @property-read WriterProfile $resource
 */
final class WriterResource extends JsonResource
{
    /** @return array{id: string, penName: string, representation: string|null, status: string} */
    public function toArray(Request $request): array
    {
        $w = $this->resource;

        return ['id' => $w->id, 'penName' => $w->pen_name, 'representation' => $w->representation, 'status' => $w->status->value];
    }
}
