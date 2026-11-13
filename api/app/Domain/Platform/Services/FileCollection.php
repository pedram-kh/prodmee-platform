<?php

namespace App\Domain\Platform\Services;

/**
 * One collection's rules (P1-04, D6), from config/prodmee/files.php.
 */
final readonly class FileCollection
{
    /**
     * @param  'user'|'company'  $owner
     * @param  list<string>  $types
     * @param  array<string, array{0: int, 1: 'cover'|'fit'}>  $variants
     */
    public function __construct(
        public string $name,
        public string $owner,
        public array $types,
        public int $maxBytes,
        public int $maxPixels,
        public int $maxSide,
        public array $variants,
    ) {}

    public function ownedByCompany(): bool
    {
        return $this->owner === 'company';
    }
}
