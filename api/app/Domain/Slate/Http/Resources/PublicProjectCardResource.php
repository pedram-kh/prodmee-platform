<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Slate\Services\PublicProject;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A project's card on a public showcase page (P2-04, D-A1): an explicit allowlist, tests assert its
 * exact keys. The rest of the one-pager is on the project's own showcase page.
 *
 * @property-read PublicProject $resource
 */
final class PublicProjectCardResource extends JsonResource
{
    /** @return array{id: string, title: string, format: array{code: string|null, name: string|null}|null, genre: array{code: string|null, name: string|null}|null, tagline: string|null, logline: string|null, cover: array{card: string, hero: string}|null} */
    public function toArray(Request $request): array
    {
        $p = $this->resource->project;
        $cover = $this->resource->cover;
        $format = ChoiceShape::of($p->format, $p->formatOption);
        $genre = ChoiceShape::of($p->genre, $p->genreOption);

        return [
            'id' => $p->id,
            'title' => $p->title,
            'format' => $format === null ? null : ['code' => $format['code'], 'name' => $format['name']],
            'genre' => $genre === null ? null : ['code' => $genre['code'], 'name' => $genre['name']],
            'tagline' => $p->tagline,
            'logline' => $p->logline,
            'cover' => $cover === null ? null : ['card' => $cover->sm, 'hero' => $cover->lg],
        ];
    }
}
