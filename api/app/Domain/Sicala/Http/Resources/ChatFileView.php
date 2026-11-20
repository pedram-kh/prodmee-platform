<?php

namespace App\Domain\Sicala\Http\Resources;

/** A file of a Sícala conversation (P2-06 C-S5); typed for the API's schema. */
final readonly class ChatFileView
{
    public function __construct(
        public string $id,
        public ?string $name,
        public string $mimeType,
        public ?int $sizeBytes,
        public ?int $pages,
        public string $status,
        public ?string $reading,
        public bool $filed,
        public ?string $removedOn,
    ) {}
}
