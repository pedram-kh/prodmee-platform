<?php

namespace App\Domain\Tenancy\Http\Controllers;

use App\Domain\Tenancy\Actions\CompanyLogo;
use App\Domain\Tenancy\Http\Requests\UpdateCompanyRequest;
use App\Domain\Tenancy\Http\Resources\CompanyResource;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanySettings;
use App\Http\Controllers\Controller;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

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
    public function update(UpdateCompanyRequest $request): CompanyResource
    {
        $company = $this->company();
        Gate::authorize('update', $company);

        DB::transaction(function () use ($request, $company): void {
            if ($request->has('name')) {
                $company->name = $request->string('name')->trim()->toString();
                $company->save();
            }
            $settings = $this->settings();
            if ($request->has('defaultLocale')) {
                $settings->default_locale = $request->string('defaultLocale')->toString();
            }
            if ($request->has('defaultCurrency')) {
                $settings->default_currency = $request->string('defaultCurrency')->toString();
            }
            $settings->save();
        });

        Log::info('company.updated', ['company_id' => $company->id, 'actor_id' => $request->user()?->getAuthIdentifier()]);

        return $this->resource($company);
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
        return new CompanyResource($company, $this->settings(), (string) $this->current->role(), app(CompanyLogo::class)->urls($company));
    }
}
