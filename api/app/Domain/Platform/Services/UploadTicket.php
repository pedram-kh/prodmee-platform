<?php

namespace App\Domain\Platform\Services;

/** What the browser needs to upload one file straight to storage (P1-04 upload flow, step 1). */
final readonly class UploadTicket
{
    /** @param  array<string, string>  $fields */
    public function __construct(
        public string $id,
        public string $url,
        public array $fields,
        public int $maxBytes,
        public string $expiresAt,
    ) {}
}
