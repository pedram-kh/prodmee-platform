<?php

namespace App\Domain\Identity\Http\Requests;

use App\Domain\Identity\Services\Profiles;
use App\Domain\Platform\Services\Http\UploadRequest;

/** Asking to upload a profile photo: JPEG, PNG or WebP, up to 8 MB (D6, P4 = A). */
final class ProfilePhotoUploadRequest extends UploadRequest
{
    public function collectionName(): string
    {
        return Profiles::PHOTO;
    }
}
