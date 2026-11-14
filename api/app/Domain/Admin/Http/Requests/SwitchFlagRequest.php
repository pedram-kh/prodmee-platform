<?php

namespace App\Domain\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Turn a registered flag on or off, globally or for one company (P1-07, D4). */
final class SwitchFlagRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'value' => ['required', 'boolean'],
            'companyId' => ['sometimes', 'nullable', 'uuid'],
        ];
    }

    public function value(): bool
    {
        return $this->boolean('value');
    }

    public function companyId(): ?string
    {
        return $this->filled('companyId') ? $this->string('companyId')->toString() : null;
    }
}
