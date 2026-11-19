<?php

namespace App\Domain\Tenancy\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Tenancy\Models\Company;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * A platform admin sets a company's storage quota (P2-05, D-B6, PQ2 = A; setter S6): a number of
 * gigabytes, or null for the platform default. Existing files are never touched; only new uploads
 * are refused past it. Recorded in the company's own log and the platform's (the size only).
 */
final class SetStorageQuota
{
    public function __construct(private readonly CurrentCompany $current, private readonly Activity $activity) {}

    public function __invoke(string $companyId, ?int $gigabytes, string $actorId): void
    {
        DB::transaction(function () use ($companyId, $gigabytes, $actorId): void {
            $company = Company::query()->whereKey($companyId)->lockForUpdate()->firstOrFail();
            $company->storage_quota_bytes = $gigabytes === null ? null : $gigabytes * 1024 * 1024 * 1024;
            $company->save();
            $properties = ['gigabytes' => $gigabytes ?? 0];
            $this->current->runAs($company->id, fn () => $this->activity->company(ActivityEvent::CompanyStorageQuotaChanged, $actorId, 'company', $company->id, $properties));
            $this->activity->platform(ActivityEvent::CompanyStorageQuotaChanged, $actorId, 'company', $company->id, $properties);
        });
        Log::info('company.storage_quota_changed', ['company_id' => $companyId, 'gigabytes' => $gigabytes, 'actor_id' => $actorId]);
    }
}
