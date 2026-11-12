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
        ];
    }
}
