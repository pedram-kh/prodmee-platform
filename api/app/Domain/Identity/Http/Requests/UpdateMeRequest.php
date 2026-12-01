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
            // CH-010 P3: an IANA time zone (PHP's list); null clears it (the server then uses UTC).
            'timeZone' => ['sometimes', 'nullable', 'string', 'timezone:all'],
            // Not changeable here: identity and access are managed elsewhere.
            'email' => ['prohibited'],
            'status' => ['prohibited'],
            'platformRole' => ['prohibited'],
            'platform_role' => ['prohibited'],
        ];
    }
}
