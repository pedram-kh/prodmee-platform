<?php

namespace App\Domain\Tenancy\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A group (CH-008): its name, how many projects it is on, and its people (shown name, membership id, role); never an email.
 *
 * @property-read array{id: string, name: string, projects: int, people: list<array{userId: string, membershipId: string, name: string, role: string}>} $resource
 */
final class GroupResource extends JsonResource
{
    /** @return array{id: string, name: string, projects: int, people: list<array{userId: string, membershipId: string, name: string, role: string}>} */
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
