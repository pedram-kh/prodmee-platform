<?php

namespace App\Domain\Tenancy\Http\Requests;

use App\Domain\Tenancy\Enums\CompanyRole;
use Illuminate\Foundation\Http\FormRequest;

final class CreateInvitationRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            // Used only if no account exists yet; required either way, so the request does not
            // depend on whether the email has an account (inventory I5).
            'name' => ['required', 'string', 'min:1', 'max:120'],
            'role' => ['required', 'string', 'in:'.implode(',', CompanyRole::values())],
        ];
    }

    public function email(): string
    {
        return mb_strtolower(trim($this->string('email')->toString()));
    }

    public function name(): string
    {
        return trim($this->string('name')->toString());
    }

    public function role(): CompanyRole
    {
        return CompanyRole::from($this->string('role')->toString());
    }
}
