<?php

namespace App\Domain\Tenancy\Http\Resources;

use App\Domain\Content\Services\ContentGate;
use App\Domain\Platform\Services\Flags;
use App\Domain\Platform\Services\ImageUrls;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanySettings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\MissingValue;

/**
 * The current company, with its settings and the signed-in member's role.
 */
final class CompanyResource extends JsonResource
{
    public function __construct(Company $company, private readonly CompanySettings $settings, private readonly string $myRole, private readonly ?ImageUrls $logo = null, private readonly bool $sicalaEnabled = true)
    {
        parent::__construct($company);
    }

    /** @return array{id: string, name: string, defaultLocale: string, defaultCurrency: string, myRole: string, logo: array{sm: string, lg: string}|null, aiModel: string|null, aiMonthlyCapUsd: int|null|MissingValue, sicalaEnabled: bool, calendarFeedsAllowed: bool, contentEnabled: bool} */
    public function toArray(Request $request): array
    {
        $company = $this->resource;
        assert($company instanceof Company);

        return [
            'id' => $company->id,
            'name' => $company->name,
            'defaultLocale' => $this->settings->default_locale,
            'defaultCurrency' => $this->settings->default_currency,
            'myRole' => $this->myRole,
            'logo' => $this->logo?->toArray(),
            // Sícala settings (P1-06): null means the platform default.
            'aiModel' => $this->settings->ai_model,
            // CH-007 F7: the monthly budget is a money amount: left out while the company's Sícala
            // costs are hidden (the flag sicala.show_costs, set only by a platform admin).
            'aiMonthlyCapUsd' => app(Flags::class)->active('sicala.show_costs', $company->id)
                ? ($this->settings->ai_monthly_cap_micros === null ? null : intdiv($this->settings->ai_monthly_cap_micros, 1_000_000))
                : new MissingValue,
            'sicalaEnabled' => (bool) $this->sicalaEnabled,
            // CH-010 P8: calendar subscribe links allowed (on by default).
            'calendarFeedsAllowed' => (bool) $this->settings->calendar_feeds_allowed,
            // CH-012 (H2a): the company's Content exists (global AND the company not kept out).
            'contentEnabled' => (bool) app(ContentGate::class)->forCompany($company->id),
        ];
    }
}
