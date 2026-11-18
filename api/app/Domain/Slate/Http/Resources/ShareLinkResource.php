<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Slate\Models\ProjectShareLink;
use App\Domain\Slate\Services\ShareTokens;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A project's live share link for those who may share it (P2-04, QA4, QA7–QA9): its URL (the token
 * decrypted for this answer only, DA-T1), the documents switch, the expiry and the views.
 *
 * @property ProjectShareLink $resource
 */
final class ShareLinkResource extends JsonResource
{
    /** @return array{url: string, shareDocuments: bool, expiresAt: string|null, viewCount: int, lastViewedAt: string|null, createdAt: string} */
    public function toArray(Request $request): array
    {
        $link = $this->resource;
        $base = config('app.web_url');
        assert(is_string($base));

        return [
            'url' => $base.'/share/'.ShareTokens::reveal($link->token_encrypted),
            'shareDocuments' => $link->share_documents,
            'expiresAt' => $link->expires_at?->toIso8601ZuluString(),
            'viewCount' => $link->view_count,
            'lastViewedAt' => $link->last_viewed_at?->toIso8601ZuluString(),
            'createdAt' => $link->created_at->toIso8601ZuluString(),
        ];
    }
}
