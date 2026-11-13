<?php

namespace App\Domain\Tenancy\Http\Requests;

use App\Domain\Platform\Services\Http\UploadRequest;
use App\Domain\Tenancy\Actions\CompanyLogo;

/** Asking to upload a company logo: JPEG, PNG or WebP, up to 2 MB (D6, P4 = A). */
final class CompanyLogoUploadRequest extends UploadRequest
{
    public function collectionName(): string
    {
        return CompanyLogo::COLLECTION;
    }
}
