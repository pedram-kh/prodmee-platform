<?php

namespace App\Domain\Admin\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A company as the console sees it (P1-07, D3): about it, never into it.
 *
 * @property-read AdminCompanyView $resource
 */
final class AdminCompanyResource extends JsonResource
{
    /** @return array{id: string, name: string, slug: string, status: string, createdAt: string, members: int, owners: list<array{id: string, name: string, displayName: string, email: string}>} */
    public function toArray(Request $request): array
    {
        $c = $this->resource;

        return ['id' => $c->id, 'name' => $c->name, 'slug' => $c->slug, 'status' => $c->status, 'createdAt' => $c->createdAt, 'members' => $c->members, 'owners' => $c->owners];
    }
}
