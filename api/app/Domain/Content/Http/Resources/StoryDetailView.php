<?php

namespace App\Domain\Content\Http\Resources;

use App\Domain\Content\Models\Story;
use App\Domain\Content\Models\StoryDocument;
use App\Domain\Platform\Services\DocumentFacts;

/** A producer's story page: the story and its materials (StoryMaterials, X13). */
final readonly class StoryDetailView
{
    /** @param  list<array{document: StoryDocument, file: DocumentFacts|null, unlocked: bool}>  $materials */
    public function __construct(public Story $story, public array $materials) {}
}
