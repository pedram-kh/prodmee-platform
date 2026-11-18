<?php

namespace App\Domain\Slate\Http\Resources;

/** A document as a public page shows it (P2-04, D-A3); typed so the spec names each field's type. */
final readonly class PublicDocumentView
{
    public function __construct(
        public string $id,
        public string $name,
        public string $kind,
        public ?int $pages,
        public ?int $size,
    ) {}
}
