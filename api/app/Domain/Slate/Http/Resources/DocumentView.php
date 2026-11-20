<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Platform\Services\DocumentFacts;
use App\Domain\Slate\Models\ProjectDocument;

/** A project document with what the reader may know about it (P2-03, D6, P15). */
final readonly class DocumentView
{
    public function __construct(
        public ProjectDocument $document,
        public DocumentFacts $file,
        public ?string $addedByName,
        public bool $canManage,
        public bool $canRemove,
        public bool $current = false,
        public bool $canTranscribe = false,
    ) {}
}
