<?php

namespace App\Domain\Greenlight\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A project's greenlight pipeline (P3; C1): `project` holds only its id, title, format, genre and
 * whether it is archived; `pipeline` is null before the pipeline starts; `can` says what the person
 * may do (start, run, decide, vote, and whether they may open the project itself).
 *
 * @property-read PipelineView $resource
 */
final class PipelineResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return $this->resource->data;
    }
}
