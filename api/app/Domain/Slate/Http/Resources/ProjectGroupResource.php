<?php

namespace App\Domain\Slate\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A group on a project (CH-008): its name and how many people it brings.
 *
 * @property-read array{id: string, name: string, count: int} $resource
 */
final class ProjectGroupResource extends JsonResource
{
    /** @return array{id: string, name: string, count: int} */
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
