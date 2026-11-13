<?php

namespace App\Domain\Tenancy\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanySettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Change the company's name, default language or default currency (owners and admins; the policy
 * decided). Records company.settings_changed with the fields that actually changed, in the same
 * transaction (P1-05, D3); nothing is recorded when nothing changed.
 */
final class UpdateCompany
{
    public function __construct(private readonly Activity $activity) {}

    /** @param  array{name?: string, default_locale?: string, default_currency?: string}  $changes */
    public function __invoke(Company $company, array $changes, string $actorId): Company
    {
        DB::transaction(function () use ($company, $changes, $actorId): void {
            $changed = [];
            if (array_key_exists('name', $changes) && $changes['name'] !== $company->name) {
                $company->name = $changes['name'];
                $company->save();
                $changed[] = 'name';
            }
            $settings = CompanySettings::query()->firstOrFail();
            foreach (['default_locale', 'default_currency'] as $field) {
                if (array_key_exists($field, $changes) && $changes[$field] !== $settings->{$field}) {
                    $settings->{$field} = $changes[$field];
                    $changed[] = $field;
                }
            }
            $settings->save();
            if ($changed !== []) {
                $this->activity->company(ActivityEvent::CompanySettingsChanged, $actorId, 'company', $company->id, ['fields' => $changed]);
            }
        });
        Log::info('company.updated', ['company_id' => $company->id, 'actor_id' => $actorId]);

        return $company;
    }
}
