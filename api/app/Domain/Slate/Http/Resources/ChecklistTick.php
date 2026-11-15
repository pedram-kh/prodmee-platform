<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Identity\Services\AccountRef;
use App\Domain\Slate\Models\ProjectChecklistItem;

/** A ticked checklist item with who ticked it (read through Identity's services). */
final readonly class ChecklistTick
{
    public function __construct(public ProjectChecklistItem $item, public ?AccountRef $by) {}
}
