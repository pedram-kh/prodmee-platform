<?php

namespace App\Support\Tenancy;

use Closure;

/**
 * Setter S2 (tenancy.md): applied to every job through Bus::pipeThrough. A RunsInCompany job runs
 * in its own company; any other job explicitly in none, so a job run inside a request (sync queue,
 * dispatchSync) never inherits the request's company (inventory I2, P-7). The previous state is
 * restored afterwards.
 */
final class WithCompany
{
    public function __construct(private readonly CurrentCompany $current) {}

    public function handle(mixed $job, Closure $next): mixed
    {
        $companyId = $job instanceof RunsInCompany ? $job->companyId() : null;

        return $this->current->runAs($companyId, fn () => $next($job));
    }
}
