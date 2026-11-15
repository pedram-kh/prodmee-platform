<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Slate\Models\ProjectCompany;

/** A partnership and the partner's name when the owner may see it (accepted at some point; P6). */
final readonly class PartnershipView
{
    public function __construct(public ProjectCompany $row, public ?string $partnerName) {}
}
