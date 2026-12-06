<?php

namespace App\Domain\Identity\Http\Requests;

use App\Domain\Identity\Enums\Locale;
use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** P4: the sign-up request (an email and the language for the email). */
final class SignupRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $email = $this->input('email');
        if (is_string($email)) {
            $this->merge(['email' => User::normaliseEmail($email)]);
        }
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'locale' => ['sometimes', 'string', Rule::in(Locale::active())],
        ];
    }

    public function email(): string
    {
        $email = $this->validated('email');

        return is_string($email) ? $email : '';
    }

    public function locale(): string
    {
        $locale = $this->validated('locale');

        return is_string($locale) ? $locale : Locale::En->value;
    }
}
