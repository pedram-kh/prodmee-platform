<?php

namespace App\Domain\Tenancy\Http\Requests;

use App\Domain\Identity\Services\Locales;
use App\Domain\Platform\Services\Flags;
use App\Domain\Tenancy\Enums\Currency;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateCompanyRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'min:1', 'max:120'],
            'defaultLocale' => ['sometimes', 'string', 'in:'.implode(',', Locales::active())],
            'defaultCurrency' => ['sometimes', 'string', 'in:'.implode(',', Currency::values())],
            // Sícala (P1-06, D9-D11): the model (null = the platform default), the monthly cap in
            // whole US dollars (null = the default $50; 0 turns paid use off), and the on/off switch.
            'aiModel' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', array_keys(self::sicalaModels()))],
            // CH-007 F7: refused while the company's Sícala costs are hidden (an amount it cannot see).
            'aiMonthlyCapUsd' => ['sometimes', Rule::prohibitedIf(fn (): bool => ! app(Flags::class)->active('sicala.show_costs', app(CurrentCompany::class)->id())), 'nullable', 'integer', 'min:0', 'max:100000'],
            'sicalaEnabled' => ['sometimes', 'boolean'],
            // CH-010 P8: calendar subscribe links (owners and admins, as every field here).
            'calendarFeedsAllowed' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<array-key, mixed> */
    private static function sicalaModels(): array
    {
        $models = config('prodmee.sicala.models');

        return is_array($models) ? $models : [];
    }
}
