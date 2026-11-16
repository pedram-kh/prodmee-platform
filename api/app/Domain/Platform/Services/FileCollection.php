<?php

namespace App\Domain\Platform\Services;

/**
 * One collection's rules (P1-04, D6), from config/prodmee/files.php. P2-03: a collection is of
 * images (decoded and re-encoded into variants) or of documents (checked by type and kept as
 * uploaded); a type may have a lower maximum than the collection's.
 */
final readonly class FileCollection
{
    /**
     * @param  'user'|'company'  $owner
     * @param  list<string>  $types
     * @param  array<string, array{0: int, 1: 'cover'|'fit', 2?: int}>  $variants  [size, mode, box height?]
     * @param  'image'|'document'  $kind
     * @param  array<string, int>  $typeMaxBytes
     */
    public function __construct(
        public string $name,
        public string $owner,
        public array $types,
        public int $maxBytes,
        public int $maxPixels,
        public int $maxSide,
        public array $variants,
        public string $kind = 'image',
        public array $typeMaxBytes = [],
    ) {}

    public function isDocument(): bool
    {
        return $this->kind === 'document';
    }

    /** The largest size allowed for this type. */
    public function maxBytesFor(string $type): int
    {
        return min($this->maxBytes, $this->typeMaxBytes[$type] ?? $this->maxBytes);
    }

    public function ownedByCompany(): bool
    {
        return $this->owner === 'company';
    }
}
