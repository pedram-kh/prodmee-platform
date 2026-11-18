<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Slate\Services\PublicShowcase;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A public showcase page (P2-04, D-A1): its title and note, the company's name and logo, and its live
 * projects as cards, in order. Tests assert the exact keys.
 *
 * @property-read PublicShowcase $resource
 */
final class PublicShowcaseResource extends JsonResource
{
    /** @return array{title: string, note: string|null, company: array{name: string, logo: array{sm: string, lg: string}|null}, projects: AnonymousResourceCollection} */
    public function toArray(Request $request): array
    {
        $s = $this->resource;

        return [
            'title' => $s->title,
            'note' => $s->note,
            'company' => $s->company,
            'projects' => PublicProjectCardResource::collection($s->projects),
        ];
    }
}
