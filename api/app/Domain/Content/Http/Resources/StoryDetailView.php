<?php

namespace App\Domain\Content\Http\Resources;

use App\Domain\Content\Models\Story;
use App\Domain\Content\Models\StoryDocument;
use App\Domain\Platform\Services\DocumentFacts;

/**
 * A producer's story page: the story and its materials (StoryMaterials, X13); run 2: the current
 * company's own request and offer on it, and what the person may do.
 */
final readonly class StoryDetailView
{
    /**
     * @param  list<array{document: StoryDocument, file: DocumentFacts|null, unlocked: bool}>  $materials
     * @param  array{access: string|null, offerId: string|null, offerStatus: string|null, ownStory: bool, canRequest: bool, canOffer: bool}  $deal
     */
    public function __construct(public Story $story, public array $materials, public array $deal) {}
}
