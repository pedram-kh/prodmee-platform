<?php

namespace App\Domain\Content\Http\Resources;

use App\Domain\Content\Models\Offer;
use App\Domain\Content\Models\OfferMessage;

/**
 * An offer as one side sees it (P4 run 2): the producer's company (its own offer, with the writer's
 * pen name) or the writer (X1, with the offering company's name). `thread` only on the deal room.
 */
final readonly class OfferView
{
    /**
     * @param  'producer'|'writer'  $side  who is looking
     * @param  list<array{message: OfferMessage, author: string|null}>|null  $thread
     */
    public function __construct(
        public Offer $offer,
        public string $side,
        public string $storyTitle,
        public string $storyFormat,
        public ?string $storyGenre,
        public string $storyStatus,
        public string $penName,
        public string $companyName,
        public ?array $thread = null,
    ) {}
}
