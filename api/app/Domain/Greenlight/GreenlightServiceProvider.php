<?php

namespace App\Domain\Greenlight;

use App\Domain\Greenlight\Sicala\Tools\AddGreenlightNoteTool;
use App\Domain\Greenlight\Sicala\Tools\CastGreenlightVoteTool;
use App\Domain\Greenlight\Sicala\Tools\CloseGreenlightVoteTool;
use App\Domain\Greenlight\Sicala\Tools\GetGreenlightTool;
use App\Domain\Greenlight\Sicala\Tools\ListGreenlightsTool;
use App\Domain\Greenlight\Sicala\Tools\MarkGreenlightNeedsDevelopmentTool;
use App\Domain\Greenlight\Sicala\Tools\NameGreenlightApproverTool;
use App\Domain\Greenlight\Sicala\Tools\ReconsiderGreenlightTool;
use App\Domain\Greenlight\Sicala\Tools\ReopenGreenlightTool;
use App\Domain\Greenlight\Sicala\Tools\ScoreGreenlightQuadrantTool;
use App\Domain\Greenlight\Sicala\Tools\SendGreenlightToCommitteeTool;
use App\Domain\Greenlight\Sicala\Tools\SetGreenlightChecklistItemTool;
use App\Domain\Greenlight\Sicala\Tools\SetGreenlightIntakeTool;
use App\Domain\Greenlight\Sicala\Tools\SetGreenlightManagerTool;
use App\Domain\Greenlight\Sicala\Tools\StartGreenlightTool;
use App\Domain\Greenlight\Sicala\Tools\SubmitGreenlightTool;
use Illuminate\Support\ServiceProvider;

/**
 * The greenlight committee (phase 3, P3-plan.md): a project's pipeline from intake to the committee's
 * vote, inside the project's own company. Partners, externals and clients never reach it (P4 = A).
 */
class GreenlightServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Sícala's greenlight tools (P3 Part B): two reads, fourteen proposals.
        $this->app->tag([
            GetGreenlightTool::class, ListGreenlightsTool::class, StartGreenlightTool::class, SetGreenlightIntakeTool::class, SetGreenlightManagerTool::class, NameGreenlightApproverTool::class, SubmitGreenlightTool::class, CastGreenlightVoteTool::class, CloseGreenlightVoteTool::class, ScoreGreenlightQuadrantTool::class, SetGreenlightChecklistItemTool::class, SendGreenlightToCommitteeTool::class, MarkGreenlightNeedsDevelopmentTool::class, ReopenGreenlightTool::class, ReconsiderGreenlightTool::class, AddGreenlightNoteTool::class,
        ], 'sicala.tools');
    }

    public function boot(): void {}
}
