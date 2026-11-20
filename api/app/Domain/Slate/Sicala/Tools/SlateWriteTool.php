<?php

namespace App\Domain\Slate\Sicala\Tools;

use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolRisk;
use App\Domain\Slate\Models\Project;
use Illuminate\Support\Facades\Gate;

/**
 * What the Slate's write tools of P2-06 C-S7 share: a proposal (write), in company conversations,
 * offered to the people of a company (a partner's people too, refused per project by authorize());
 * never to an external (D-C1).
 */
abstract class SlateWriteTool implements Tool
{
    public function risk(): ToolRisk
    {
        return ToolRisk::Write;
    }

    public function doors(): array
    {
        return ['company'];
    }

    public function allowed(ToolContext $context): bool
    {
        return in_array($context->role, ['owner', 'admin', 'member'], true) && Gate::forUser($context->user)->allows('viewAny', Project::class);
    }
}
