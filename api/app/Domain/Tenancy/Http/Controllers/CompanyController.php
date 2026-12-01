<?php

namespace App\Domain\Tenancy\Http\Controllers;

use App\Domain\Platform\Services\Flags;
use App\Domain\Tenancy\Actions\CompanyLogo;
use App\Domain\Tenancy\Actions\UpdateCompany;
use App\Domain\Tenancy\Http\Requests\UpdateCompanyRequest;
use App\Domain\Tenancy\Http\Resources\CompanyResource;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanySettings;
use App\Http\Controllers\Controller;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\Gate;

/**
 * The company named in X-Company: its name and settings.
 */
final class CompanyController extends Controller
{
    public function __construct(private readonly CurrentCompany $current) {}

    /**
     * The current company, its settings and your role in it.
     */
    public function show(): CompanyResource
    {
        $company = $this->company();
        Gate::authorize('view', $company);

        return $this->resource($company);
    }

    /**
     * Change the company's name, default language or default currency (owners and admins).
     */
    public function update(UpdateCompanyRequest $request, UpdateCompany $update): CompanyResource
    {
        $company = $this->company();
        Gate::authorize('update', $company);

        $changes = [];
        if ($request->has('name')) {
            $changes['name'] = $request->string('name')->trim()->toString();
        }
        if ($request->has('defaultLocale')) {
            $changes['default_locale'] = $request->string('defaultLocale')->toString();
        }
        if ($request->has('defaultCurrency')) {
            $changes['default_currency'] = $request->string('defaultCurrency')->toString();
        }
        if ($request->has('aiModel')) {
            $changes['ai_model'] = $request->filled('aiModel') ? $request->string('aiModel')->toString() : null;
        }
        if ($request->has('aiMonthlyCapUsd')) {
            $changes['ai_monthly_cap_micros'] = $request->filled('aiMonthlyCapUsd') ? $request->integer('aiMonthlyCapUsd') * 1_000_000 : null;
        }
        if ($request->has('sicalaEnabled')) {
            $changes['sicala_enabled'] = $request->boolean('sicalaEnabled');
        }
        if ($request->has('calendarFeedsAllowed')) {
            $changes['calendar_feeds_allowed'] = $request->boolean('calendarFeedsAllowed');
        }
        $actorId = $request->user()?->getAuthIdentifier();
        assert(is_string($actorId));

        return $this->resource($update($company, $changes, $actorId));
    }

    private function company(): Company
    {
        return Company::query()->findOrFail($this->current->require());
    }

    private function settings(): CompanySettings
    {
        return CompanySettings::query()->firstOrFail();
    }

    private function resource(Company $company): CompanyResource
    {
        return new CompanyResource($company, $this->settings(), (string) $this->current->role(), app(CompanyLogo::class)->urls($company), app(Flags::class)->active('sicala.enabled', $company->id));
    }
}
