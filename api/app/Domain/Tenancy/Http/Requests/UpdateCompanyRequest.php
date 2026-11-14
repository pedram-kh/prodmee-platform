<?php

namespace App\Domain\Tenancy\Http\Requests;

use App\Domain\Identity\Services\Locales;
use App\Domain\Tenancy\Enums\Currency;
use Illuminate\Foundation\Http\FormRequest;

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
            'aiModel' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', array_keys(self::models()))],
            'aiMonthlyCapUsd' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000'],
            'sicalaEnabled' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<array-key, mixed> */
    private static function models(): array
    {
        $models = config('prodmee.sicala.models');

        return is_array($models) ? $models : [];
    }
}
