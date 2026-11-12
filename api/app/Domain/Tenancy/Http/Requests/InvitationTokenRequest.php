<?php

namespace App\Domain\Tenancy\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The invitation link token, sent in the body so it never appears in an API URL. */
final class InvitationTokenRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['token' => ['required', 'string', 'max:200']];
    }

    public function token(): string
    {
        return $this->string('token')->toString();
    }
}
