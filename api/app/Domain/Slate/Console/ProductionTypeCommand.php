<?php

namespace App\Domain\Slate\Console;

use App\Domain\Slate\Models\Project;
use App\Domain\Tenancy\Services\Companies;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Log;

/**
 * CH-009 F11a (Pedram 2026-11-30): set Co-production on the projects that are shared with a partner
 * company today (an active partnership) and are still Proprietary, the column's default. Inside each
 * company in turn (setter S3: the company is named explicitly). Archived projects count. A project
 * already Co-production or Service is never touched; a second run changes nothing.
 */
final class ProductionTypeCommand extends Command
{
    protected $signature = 'projects:production-type {--dry-run : Count only; change nothing} {--limit=500 : At most this many projects in this run}';

    protected $description = 'Set Co-production on Proprietary projects that have an active partner company (CH-009 F11a)';

    public function handle(Companies $companies, CurrentCompany $current): int
    {
        $dry = (bool) $this->option('dry-run');
        $limit = max(1, (int) (is_numeric($l = $this->option('limit')) ? $l : 500));
        $found = 0;
        $changed = 0;
        $companiesTouched = 0;

        foreach ($companies->ids() as $companyId) {
            if ($found >= $limit) {
                break;
            }
            [$n, $c] = $current->runAs($companyId, function () use ($dry, $limit, $found): array {
                $projects = self::shared(Project::query()->withTrashed())
                    ->where('production_type', 'proprietary')
                    ->orderBy('id')->limit($limit - $found)->get();
                $changed = 0;
                if (! $dry) {
                    foreach ($projects as $project) {
                        $project->production_type = 'coproduction';
                        $project->save();
                        $changed++;
                    }
                }

                return [$projects->count(), $changed];
            });
            $found += $n;
            $changed += $c;
            $companiesTouched += $n > 0 ? 1 : 0;
        }

        Log::info('projects.production_type', ['found' => $found, 'changed' => $changed, 'companies' => $companiesTouched, 'dry_run' => $dry]);
        $this->info($dry
            ? "[dry-run] would set Co-production on {$found} project(s) in {$companiesTouched} company(ies); nothing changed."
            : "set Co-production on {$changed} project(s) in {$companiesTouched} company(ies).");

        return self::SUCCESS;
    }

    /**
     * Projects of the current company with an active partner company.
     *
     * @param  Builder<Project>  $query
     * @return Builder<Project>
     */
    private static function shared(Builder $query): Builder
    {
        return $query->whereExists(fn (QueryBuilder $on) => $on->from('project_companies')
            ->whereColumn('project_companies.company_id', 'projects.company_id')
            ->whereColumn('project_companies.project_id', 'projects.id')
            ->where('project_companies.status', 'active'));
    }
}
