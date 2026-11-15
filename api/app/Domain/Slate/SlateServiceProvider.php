<?php

namespace App\Domain\Slate;

use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectOption;
use App\Domain\Slate\Policies\ProjectOptionPolicy;
use App\Domain\Slate\Policies\ProjectPolicy;
use App\Domain\Slate\Services\PartnerAccess;
use App\Domain\Slate\Services\ProjectAccess;
use App\Domain\Slate\Sicala\Tools\GetProject;
use App\Domain\Slate\Sicala\Tools\SearchProjects;
use Illuminate\Support\Facades\Gate;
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
        // Sícala's Slate tools (P2-01, D8): read only; write tools are P2-06's.
        $this->app->tag([SearchProjects::class, GetProject::class], 'sicala.tools');
    }

    public function boot(): void
    {
        Gate::policy(Project::class, ProjectPolicy::class);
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
