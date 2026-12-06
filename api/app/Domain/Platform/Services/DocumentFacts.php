<?php

namespace App\Domain\Platform\Services;

/**
 * A stored document as other domains see it (P2-03): never a URL, never its key outside Platform.
 * `pages` is a PDF's page count when it could be read (C1); `encrypted` a PDF with `/Encrypt`.
 * P2-06 (C-S3, C-S4): `pdf` is `ok`, `protected` or `unreadable` (null before P2-06 or without
 * poppler); `reading` is `text`, `mixed`, `scanned`, `too_long` or `unreadable`; `hasText` when its
 * whole text is kept; `transcribed` when that text was transcribed by AI; `pagesWithoutText` the
 * pages of a mixed PDF that have no text; `transcription` a running or stopped transcription.
 * P4: a person's own document (a writer's story material) has `userId` set and `companyId` empty.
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
        public ?string $pdf = null,
        public ?string $reading = null,
        public bool $hasText = false,
        public bool $transcribed = false,
        public ?int $textChars = null,
        /** @var list<int> */
        public array $pagesWithoutText = [],
        /** @var array{status: string, done: int, pages: int}|null */
        public ?array $transcription = null,
        public ?string $checksum = null,
        public ?string $userId = null,
    ) {}

    public function ready(): bool
    {
        return $this->status === 'ready';
    }
}
