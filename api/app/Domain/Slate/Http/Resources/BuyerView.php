<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Slate\Models\Buyer;

/** A buyer for its resource: the pitches the person may see, and whether they may delete it (P2-04). */
final readonly class BuyerView
{
    public function __construct(public Buyer $buyer, public int $pitchCount, public bool $canDelete) {}
}
