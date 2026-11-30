<?php

namespace App\Domain\Slate\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A person on a project (P2-02, D4, D5): their user id, name, photo and whether they are external.
 * Never an email. Half 2 walk G1: `companyId`, the company they are on the project for (the list's
 * `meta.companies` names it).
 *
 * @property-read ProjectPerson $resource
 */
final class ProjectPersonResource extends JsonResource
{
    /**
     * CH-008: `direct` (on the project themself) and `via` (the groups that bring them, A–Z).
     *
     * @return array{id: string, name: string, photo: array{sm: string, lg: string}|null, external: bool, companyId: string, direct: bool, via: list<string>}
     */
    public function toArray(Request $request): array
    {
        $p = $this->resource;

        return ['id' => $p->id, 'name' => $p->name, 'photo' => $p->photo, 'external' => $p->external, 'companyId' => $p->companyId, 'direct' => $p->direct, 'via' => $p->via];
    }
}
