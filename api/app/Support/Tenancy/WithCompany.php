<?php

namespace App\Support\Tenancy;

use App\Domain\Tenancy\Services\Companies;
use Closure;
use Illuminate\Support\Facades\Log;

/**
 * Setter S2 (tenancy.md): applied to every job through Bus::pipeThrough. A RunsInCompany job runs
 * in its own company; any other job explicitly in none, so a job run inside a request (sync queue,
 * dispatchSync) never inherits the request's company (inventory I2, P-7). The previous state is
 * restored afterwards.
 *
 * TD-046 (Staging S-03): a company job whose company is suspended is skipped, not run, and logged.
 * The job counts as handled (it does not retry); nothing of the company changes while it is suspended.
 */
final class WithCompany
{
    public function __construct(private readonly CurrentCompany $current) {}

    public function handle(mixed $job, Closure $next): mixed
    {
        $companyId = $job instanceof RunsInCompany ? $job->companyId() : null;
        if ($companyId !== null && ! app(Companies::class)->isActive($companyId)) {
            Log::info('job.skipped', ['job' => $job::class, 'company_id' => $companyId, 'reason' => 'company_suspended']);

            return null;
        }

        return $this->current->runAs($companyId, fn () => $next($job));
    }
}
