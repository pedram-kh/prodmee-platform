<?php

namespace App\Domain\Tenancy\Http\Requests;

use App\Domain\Tenancy\Enums\CompanyRole;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateMemberRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'role' => ['required', 'string', 'in:'.implode(',', CompanyRole::values())],
        ];
    }

    public function role(): CompanyRole
    {
        return CompanyRole::from($this->string('role')->toString());
    }
}
