<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Slate\Services\PublicProject;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A project on a public share or showcase page (P2-04, DA-T10, D-A1, D-A3): an explicit allowlist,
 * and tests assert its exact keys. Never the stage, origin, budget, notes, comments, checklist,
 * people, partners, links or any id but its documents'. Not the project's id either (P2-04 re-walk
 * R1): the page never reads it; a showcase's project page has it in its own address, and the
 * showcase's cards (PublicProjectCardResource) keep it for that address. Documents carry no URL:
 * each is opened through the public endpoint's 60-second link. The cover's URLs live 15 minutes.
 *
 * @property PublicProject $resource
 */
final class PublicProjectResource extends JsonResource
{
    /** @return array{title: string, format: array{code: string|null, name: string|null}|null, genre: array{code: string|null, name: string|null}|null, tagline: string|null, logline: string|null, concept: string|null, whyNow: string|null, references: string|null, participants: string|null, language: string|null, episodes: string|null, territory: string|null, packaging: string|null, cover: array{card: string, hero: string}|null, documents: AnonymousResourceCollection, company: array{name: string, logo: array{sm: string, lg: string}|null}} */
    public function toArray(Request $request): array
    {
        $page = $this->resource;
        $p = $page->project;
        $format = ChoiceShape::of($p->format, $p->formatOption);
        $genre = ChoiceShape::of($p->genre, $p->genreOption);

        return [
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
            'documents' => PublicDocumentResource::collection(array_map(
                fn (array $d) => new PublicDocumentView($d['document']->id, $d['document']->label ?? $d['file']->originalName ?? 'document', DocumentResource::KINDS[$d['file']->mimeType] ?? 'file', $d['file']->pages, $d['file']->sizeBytes),
                $page->documents,
            )),
            'company' => $page->company,
        ];
    }
}
