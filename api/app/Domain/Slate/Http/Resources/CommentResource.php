<?php

namespace App\Domain\Slate\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An internal comment (P2-01, D7). `author` is null once the account is gone; `authorName` is
 * then the name an imported comment kept, or null ("Deleted user" on the web). `canDelete`: the
 * author, an owner or an admin.
 *
 * @property-read CommentView $resource
 */
final class CommentResource extends JsonResource
{
    /** @return array{id: string, body: string, author: array{id: string, name: string, photo: array{sm: string, lg: string}|null}|null, authorName: string|null, createdAt: string, canDelete: bool} */
    public function toArray(Request $request): array
    {
        $v = $this->resource;

        return [
            'id' => $v->comment->id,
            'body' => $v->comment->body,
            'author' => $v->author === null ? null : [
                'id' => $v->author->id,
                'name' => $v->card->displayName ?? $v->author->name,
                'photo' => $v->card?->photo?->toArray(),
            ],
            'authorName' => $v->comment->author_name,
            'createdAt' => $v->comment->created_at->toIso8601ZuluString(),
            'canDelete' => $v->canDelete,
        ];
    }
}
