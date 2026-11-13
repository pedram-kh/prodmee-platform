<?php

namespace App\Domain\Tenancy\Http\Resources;

use App\Domain\Platform\Services\ImageUrls;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanySettings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The current company, with its settings and the signed-in member's role.
 */
final class CompanyResource extends JsonResource
{
    public function __construct(Company $company, private readonly CompanySettings $settings, private readonly string $myRole, private readonly ?ImageUrls $logo = null)
    {
        parent::__construct($company);
    }

    /** @return array{id: string, name: string, defaultLocale: string, defaultCurrency: string, myRole: string, logo: array{sm: string, lg: string}|null} */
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
        ];
    }
}
