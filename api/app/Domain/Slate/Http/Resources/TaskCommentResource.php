<?php

namespace App\Domain\Slate\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A comment on a task (CH-010), the project comment's shape: the author's shown name and photo (null
 * when the account is gone), never an email; `canDelete`: the author, an owner or an admin.
 *
 * @property-read array{id: string, body: string, author: array{id: string, name: string, photo: array{sm: string, lg: string}|null}|null, createdAt: string, canDelete: bool} $resource
 */
final class TaskCommentResource extends JsonResource
{
    /** @return array{id: string, body: string, author: array{id: string, name: string, photo: array{sm: string, lg: string}|null}|null, createdAt: string, canDelete: bool} */
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
