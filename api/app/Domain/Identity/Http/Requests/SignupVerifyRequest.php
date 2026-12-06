<?php

namespace App\Domain\Identity\Http\Requests;

use App\Domain\Identity\Enums\Locale;
use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** P4: the sign-up's second step: the code, the person's name and their pen name. */
final class SignupVerifyRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $email = $this->input('email');
        $code = $this->input('code');
        $name = $this->input('name');
        $pen = $this->input('penName');
        $this->merge([
            'email' => is_string($email) ? User::normaliseEmail($email) : $email,
            'code' => is_string($code) ? preg_replace('/\s+/', '', $code) : $code,
            'name' => is_string($name) ? trim($name) : $name,
            'penName' => is_string($pen) ? trim($pen) : $pen,
        ]);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
            'name' => ['required', 'string', 'min:1', 'max:120'],
            'penName' => ['required', 'string', 'min:1', 'max:80'],
            'locale' => ['sometimes', 'string', Rule::in(Locale::active())],
        ];
    }

    public function email(): string
    {
        return $this->text('email');
    }

    public function code(): string
    {
        return $this->text('code');
    }

    public function name(): string
    {
        return $this->text('name');
    }

    public function penName(): string
    {
        return $this->text('penName');
    }

    public function locale(): string
    {
        $locale = $this->validated('locale');

        return is_string($locale) ? $locale : Locale::En->value;
    }

    private function text(string $key): string
    {
        $value = $this->validated($key);

        return is_string($value) ? $value : '';
    }
}
