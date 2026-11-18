<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Slate\Services\PublicProject;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A project on a public share or showcase page (P2-04, DA-T10, D-A1, D-A3): an explicit allowlist,
 * and tests assert its exact keys. Never the stage, origin, budget, notes, comments, checklist,
 * people, partners, links or any id but the project's and its documents'. Documents carry no URL:
 * each is opened through the public endpoint's 60-second link. The cover's URLs live 15 minutes.
 *
 * @property PublicProject $resource
 */
final class PublicProjectResource extends JsonResource
{
    /** @return array{id: string, title: string, format: array{code: string|null, name: string|null}|null, genre: array{code: string|null, name: string|null}|null, tagline: string|null, logline: string|null, concept: string|null, whyNow: string|null, references: string|null, participants: string|null, language: string|null, episodes: string|null, territory: string|null, packaging: string|null, cover: array{card: string, hero: string}|null, documents: list<array{id: string, name: string, kind: string, pages: int|null, size: int|null}>, company: array{name: string, logo: array{sm: string, lg: string}|null}} */
    public function toArray(Request $request): array
    {
        $page = $this->resource;
        $p = $page->project;
        $format = ChoiceShape::of($p->format, $p->formatOption);
        $genre = ChoiceShape::of($p->genre, $p->genreOption);

        return [
            'id' => $p->id,
            'title' => $p->title,
            'format' => $format === null ? null : ['code' => $format['code'], 'name' => $format['name']],
            'genre' => $genre === null ? null : ['code' => $genre['code'], 'name' => $genre['name']],
            'tagline' => $p->tagline,
            'logline' => $p->logline,
            'concept' => $p->concept,
            'whyNow' => $p->why_now,
            'references' => $p->references_text,
            'participants' => $p->participants,
            'language' => $p->language,
            'episodes' => $p->episodes,
            'territory' => $p->territory,
            'packaging' => $p->packaging,
            'cover' => $page->cover === null ? null : ['card' => $page->cover->sm, 'hero' => $page->cover->lg],
            'documents' => array_map(fn (array $d) => [
                'id' => $d['document']->id,
                'name' => $d['document']->label ?? $d['file']->originalName ?? 'document',
                'kind' => DocumentResource::KINDS[$d['file']->mimeType] ?? 'file',
                'pages' => $d['file']->pages,
                'size' => $d['file']->sizeBytes,
            ], $page->documents),
            'company' => $page->company,
        ];
    }
}
