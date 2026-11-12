<?php

namespace App\Domain\Identity\Http\Requests;

use App\Domain\Identity\Enums\Locale;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateMeRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'min:1', 'max:120'],
            'locale' => ['sometimes', 'string', 'in:'.implode(',', Locale::active())],
            // Not changeable here: identity and access are managed elsewhere.
            'email' => ['prohibited'],
            'status' => ['prohibited'],
            'platformRole' => ['prohibited'],
            'platform_role' => ['prohibited'],
        ];
    }
}
