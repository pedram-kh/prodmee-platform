<?php

namespace App\Domain\Slate;

use App\Domain\Platform\Services\Files;
use App\Domain\Slate\Actions\ProjectCover;
use App\Domain\Slate\Console\CopyTaskAssigneesCommand;
use App\Domain\Slate\Console\ProductionTypeCommand;
use App\Domain\Slate\Console\TasksDueTomorrowCommand;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectDocument;
use App\Domain\Slate\Models\ProjectOption;
use App\Domain\Slate\Policies\ProjectOptionPolicy;
use App\Domain\Slate\Policies\ProjectPolicy;
use App\Domain\Slate\Services\PartnerAccess;
use App\Domain\Slate\Services\ProjectAccess;
use App\Domain\Slate\Services\ProjectDocuments;
use App\Domain\Slate\Sicala\Tools\AddBudgetLineTool;
use App\Domain\Slate\Sicala\Tools\AddBuyerTool;
use App\Domain\Slate\Sicala\Tools\AddDistributionContactTool;
use App\Domain\Slate\Sicala\Tools\AddProjectCommentTool;
use App\Domain\Slate\Sicala\Tools\AddProjectLinkTool;
use App\Domain\Slate\Sicala\Tools\AddProjectPeopleTool;
use App\Domain\Slate\Sicala\Tools\AddTalentCandidateTool;
use App\Domain\Slate\Sicala\Tools\CompleteTaskTool;
use App\Domain\Slate\Sicala\Tools\CreateEventTool;
use App\Domain\Slate\Sicala\Tools\CreatePitchTool;
use App\Domain\Slate\Sicala\Tools\CreateProjectTool;
use App\Domain\Slate\Sicala\Tools\CreateTaskTool;
use App\Domain\Slate\Sicala\Tools\DeleteTaskTool;
use App\Domain\Slate\Sicala\Tools\GetProject;
use App\Domain\Slate\Sicala\Tools\ListEventsTool;
use App\Domain\Slate\Sicala\Tools\MoveProjectStageTool;
use App\Domain\Slate\Sicala\Tools\OpenPageTool;
use App\Domain\Slate\Sicala\Tools\PlaceFileTool;
use App\Domain\Slate\Sicala\Tools\RemoveProjectPersonTool;
use App\Domain\Slate\Sicala\Tools\SearchProjects;
use App\Domain\Slate\Sicala\Tools\SearchTasks;
use App\Domain\Slate\Sicala\Tools\SetChecklistItemTool;
use App\Domain\Slate\Sicala\Tools\SetProjectCoverTool;
use App\Domain\Slate\Sicala\Tools\SetTalentStatusTool;
use App\Domain\Slate\Sicala\Tools\UpdatePitchStatusTool;
use App\Domain\Slate\Sicala\Tools\UpdateProjectTool;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The Slate door (phase 2; P2-01): projects, the stage board, checklist, comments, links, and a
 * company's own formats and genres. Policies, the project binding and Sícala tools are here.
 */
class SlateServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Sícala's Slate tools (P2-01, D8: read; P2-06 C-S2: the project writes, each a proposal).
        $this->app->tag([
            SearchProjects::class, GetProject::class,
            CreateProjectTool::class, UpdateProjectTool::class, MoveProjectStageTool::class, SetChecklistItemTool::class,
            AddProjectCommentTool::class, AddProjectLinkTool::class, AddProjectPeopleTool::class, RemoveProjectPersonTool::class,
            PlaceFileTool::class, SetProjectCoverTool::class,
            AddBuyerTool::class, CreatePitchTool::class, UpdatePitchStatusTool::class, AddBudgetLineTool::class, AddTalentCandidateTool::class, SetTalentStatusTool::class, AddDistributionContactTool::class, OpenPageTool::class,
            // CH-010 T8: tasks.
            SearchTasks::class, CreateTaskTool::class, CompleteTaskTool::class, DeleteTaskTool::class,
            ListEventsTool::class, CreateEventTool::class,
        ], 'sicala.tools');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            // CH-009 F11a: the one-off production type command (dry run first).
            $this->commands([ProductionTypeCommand::class, TasksDueTomorrowCommand::class, CopyTaskAssigneesCommand::class]);
        }
        Gate::policy(Project::class, ProjectPolicy::class);

        // Public share and showcase pages (P2-04, DA-T7): 60 requests a minute per IP. Misses (20 per
        // 10 minutes per IP) are counted in PublicShareController. Never keyed by the token.
        RateLimiter::for('public-share', fn (Request $request): Limit => Limit::perMinute(60)->by('public-share:ip:'.$request->ip()));

        // P2-03: project documents in Platform's files. The link is made at confirm; a refused file
        // (at confirm or in the worker, which runs in the owner company) takes its link off the list;
        // prune keeps a file while a live link or a cover names it.
        $files = $this->app->make(Files::class);
        $files->onReady(ProjectDocuments::FILES, fn () => null);
        $files->onRejected(ProjectDocuments::FILES, function (string $fileId): void {
            ProjectDocument::query()->where('file_id', $fileId)->first()?->delete();
        });
        $cover = $this->app->make(ProjectCover::class);
        $files->onReady(ProjectCover::COLLECTION, $cover->ready(...));
        $files->referencedBy(ProjectCover::COLLECTION, $cover->inUse(...));
        $files->referencedBy(ProjectDocuments::FILES, function (array $fileIds): array {
            /** @var list<string> $ids */
            $ids = ProjectDocument::query()->whereIn('file_id', $fileIds)->pluck('file_id')->all();

            return $ids;
        });
        Gate::policy(ProjectOption::class, ProjectOptionPolicy::class);

        // {project} resolves through the one visibility rule (D3): a project you cannot see, of
        // another company, or a made-up id are the same 404. Archived projects are included (read
        // only). The `company` middleware runs before bindings (bootstrap/app.php). P2-02 half 2: else
        // a project another company shares with this one, carrying its grant (tenancy.md X5a).
        Route::bind('project', function (string $value): Project {
            return $this->app->make(ProjectAccess::class)->find($value)
                ?? $this->app->make(PartnerAccess::class)->find($value)
                ?? throw new NotFoundHttpException;
        });
    }
}
