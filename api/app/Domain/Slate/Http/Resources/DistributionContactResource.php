<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Slate\Models\DistributionContact;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A contact on a project's distribution list (P2-05, DB-7 = A): the owner company's internal people
 * on the project only.
 *
 * @property-read DistributionContact $resource
 */
final class DistributionContactResource extends JsonResource
{
    /** @return array{id: string, name: string, email: string|null, group: string} */
    public function toArray(Request $request): array
    {
        return ['id' => $this->resource->id, 'name' => $this->resource->name, 'email' => $this->resource->email, 'group' => $this->resource->audience_group];
    }
}
