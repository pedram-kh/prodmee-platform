<?php

namespace App\Domain\Platform\Services;

/** Where an upload stands (P1-04 upload flow, step 5: the browser polls it). */
final readonly class UploadState
{
    public function __construct(
        public string $id,
        public string $status,
        public ?string $reason,
        public ?ImageUrls $urls,
    ) {}
}
