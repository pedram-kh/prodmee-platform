<?php

namespace App\Domain\Slate\Http\Requests;

use App\Domain\Platform\Services\Http\UploadRequest;
use App\Domain\Slate\Actions\ProjectCover;

/** Asking to upload a project's cover: JPEG, PNG or WebP, up to 20 MB (P2-03, D8). */
final class CoverUploadRequest extends UploadRequest
{
    public function collectionName(): string
    {
        return ProjectCover::COLLECTION;
    }
}
