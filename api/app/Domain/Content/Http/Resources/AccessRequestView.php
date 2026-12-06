<?php

namespace App\Domain\Content\Http\Resources;

use App\Domain\Content\Models\StoryAccessRequest;

/** A company's access request as the writer sees it (X2): the company's and the requester's names. */
final readonly class AccessRequestView
{
    public function __construct(public StoryAccessRequest $request, public string $companyName, public ?string $requesterName) {}
}
