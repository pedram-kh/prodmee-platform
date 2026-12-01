<?php

namespace App\Domain\Tenancy\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Platform\Services\Flags;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanySettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Change the company's name, default language or default currency, or its Sícala model, monthly
 * cap and on/off switch (P1-06) (owners and admins; the policy
 * decided). Records company.settings_changed with the fields that actually changed, in the same
 * transaction (P1-05, D3); nothing is recorded when nothing changed.
 */
final class UpdateCompany
{
    public function __construct(private readonly Activity $activity, private readonly Flags $flags) {}

    /** @param  array{name?: string, default_locale?: string, default_currency?: string, ai_model?: string|null, ai_monthly_cap_micros?: int|null, sicala_enabled?: bool, calendar_feeds_allowed?: bool}  $changes */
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
            if (array_key_exists('default_locale', $changes) && $changes['default_locale'] !== $settings->default_locale) {
                $settings->default_locale = $changes['default_locale'];
                $changed[] = 'default_locale';
            }
            if (array_key_exists('default_currency', $changes) && $changes['default_currency'] !== $settings->default_currency) {
                $settings->default_currency = $changes['default_currency'];
                $changed[] = 'default_currency';
            }
            if (array_key_exists('ai_model', $changes) && $changes['ai_model'] !== $settings->ai_model) {
                $settings->ai_model = $changes['ai_model'];
                $changed[] = 'ai_model';
            }
            if (array_key_exists('ai_monthly_cap_micros', $changes) && $changes['ai_monthly_cap_micros'] !== $settings->ai_monthly_cap_micros) {
                $settings->ai_monthly_cap_micros = $changes['ai_monthly_cap_micros'];
                $changed[] = 'ai_monthly_cap';
            }
            if (array_key_exists('calendar_feeds_allowed', $changes) && $changes['calendar_feeds_allowed'] !== (bool) $settings->calendar_feeds_allowed) {
                $settings->calendar_feeds_allowed = $changes['calendar_feeds_allowed'];
                $changed[] = 'calendar_feeds_allowed';
            }
            $settings->save();
            // Sícala on or off for this company (P1-06, D11): a company flag, recorded as flag.changed.
            if (array_key_exists('sicala_enabled', $changes)) {
                $before = $this->flags->active('sicala.enabled', $company->id);
                if ($before !== $changes['sicala_enabled']) {
                    $this->flags->set('sicala.enabled', $changes['sicala_enabled'], $company->id);
                    $this->activity->company(ActivityEvent::FlagChanged, $actorId, 'company', $company->id, ['flag' => 'sicala.enabled', 'from' => $before, 'to' => $changes['sicala_enabled']]);
                }
            }
            if ($changed !== []) {
                $this->activity->company(ActivityEvent::CompanySettingsChanged, $actorId, 'company', $company->id, ['fields' => $changed]);
            }
        });
        Log::info('company.updated', ['company_id' => $company->id, 'actor_id' => $actorId]);

        return $company;
    }
}
