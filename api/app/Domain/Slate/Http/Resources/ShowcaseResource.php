<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Slate\Services\ShareTokens;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A showcase for the company's people who see all its projects (P2-04, DA-T14): its URL (the token
 * decrypted for this answer only), title, note, projects, the documents switch, expiry and views.
 *
 * @property-read ShowcaseView $resource
 */
final class ShowcaseResource extends JsonResource
{
    /** @return array{id: string, title: string, note: string|null, url: string, projects: list<array{id: string, title: string}>, shareDocuments: bool, expiresAt: string|null, viewCount: int, lastViewedAt: string|null, createdAt: string} */
    public function toArray(Request $request): array
    {
        $s = $this->resource->showcase;
        $base = config('app.web_url');
        assert(is_string($base));

        return [
            'id' => $s->id,
            'title' => $s->title,
            'note' => $s->note,
            'url' => $base.'/s/'.ShareTokens::reveal($s->token_encrypted),
            'projects' => $this->resource->projects,
            'shareDocuments' => $s->share_documents,
            'expiresAt' => $s->expires_at?->toIso8601ZuluString(),
            'viewCount' => $s->view_count,
            'lastViewedAt' => $s->last_viewed_at?->toIso8601ZuluString(),
            'createdAt' => $s->created_at->toIso8601ZuluString(),
        ];
    }
}
