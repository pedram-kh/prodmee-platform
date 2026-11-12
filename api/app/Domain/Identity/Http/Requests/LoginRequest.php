<?php

namespace App\Domain\Identity\Http\Requests;

use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class LoginRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $email = $this->input('email');
        $code = $this->input('code');
        $this->merge([
            'email' => is_string($email) ? User::normaliseEmail($email) : $email,
            'code' => is_string($code) ? preg_replace('/\s+/', '', $code) : $code,
        ]);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
        ];
    }

    public function email(): string
    {
        $email = $this->validated('email');

        return is_string($email) ? $email : '';
    }

    public function code(): string
    {
        $code = $this->validated('code');

        return is_string($code) ? $code : '';
    }
}
