<?php

namespace App\Domain\Slate;

use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectOption;
use App\Domain\Slate\Policies\ProjectOptionPolicy;
use App\Domain\Slate\Policies\ProjectPolicy;
use App\Domain\Slate\Services\ProjectAccess;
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
    public function register(): void {}

    public function boot(): void
    {
        Gate::policy(Project::class, ProjectPolicy::class);
        Gate::policy(ProjectOption::class, ProjectOptionPolicy::class);

        // {project} resolves through the one visibility rule (D3): a project you cannot see, of
        // another company, or a made-up id are the same 404. Archived projects are included (read
        // only). The `company` middleware runs before bindings (bootstrap/app.php).
        Route::bind('project', function (string $value): Project {
            return $this->app->make(ProjectAccess::class)->find($value) ?? throw new NotFoundHttpException;
        });
    }
}
