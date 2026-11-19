<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Slate\Models\TalentCandidate;

/** A shortlist name for its resource, and whether the person may edit and remove it (P2-05). */
final readonly class TalentCandidateView
{
    public function __construct(public TalentCandidate $candidate, public bool $canEdit, public bool $canRemove) {}
}
