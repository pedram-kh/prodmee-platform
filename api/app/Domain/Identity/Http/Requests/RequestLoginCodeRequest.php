<?php

namespace App\Domain\Identity\Http\Requests;

use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class RequestLoginCodeRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $email = $this->input('email');
        if (is_string($email)) {
            $this->merge(['email' => User::normaliseEmail($email)]);
        }
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['email' => ['required', 'string', 'email:rfc', 'max:254']];
    }

    public function email(): string
    {
        $email = $this->validated('email');

        return is_string($email) ? $email : '';
    }
}
