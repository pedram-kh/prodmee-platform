<?php

namespace App\Domain\Greenlight\Sicala\Tools;

use App\Domain\Greenlight\Sicala\GreenlightTools;
use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolRisk;

/**
 * What the greenlight's write tools share (P3 Part B): a proposal the person confirms (a vote, a close
 * and a final decision always are), in company conversations, offered to owners, admins and members
 * (never an external); authorize() runs the route's rule before the card and again at confirm.
 */
abstract class GreenlightWriteTool implements Tool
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
        return GreenlightTools::offered($context);
    }

    /** @return array<string, mixed> */
    protected static function projectSchema(): array
    {
        return ['projectId' => ['type' => 'string', 'description' => 'The project id (from search_projects, list_greenlights or the context)']];
    }
}
