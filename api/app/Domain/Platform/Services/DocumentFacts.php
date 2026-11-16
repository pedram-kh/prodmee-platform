<?php

namespace App\Domain\Platform\Services;

/**
 * A stored document as other domains see it (P2-03): never a URL, never its key outside Platform.
 * `pages` is a PDF's page count when it could be read (C1); `encrypted` a PDF with `/Encrypt`.
 */
final readonly class DocumentFacts
{
    public function __construct(
        public string $id,
        public string $companyId,
        public string $status,
        public string $mimeType,
        public ?int $sizeBytes,
        public ?string $originalName,
        public ?int $pages,
        public bool $encrypted,
        public ?string $uploadedBy,
        public string $key,
        public ?int $width = null,
        public ?int $height = null,
        public ?string $rejectionReason = null,
    ) {}

    public function ready(): bool
    {
        return $this->status === 'ready';
    }
}
