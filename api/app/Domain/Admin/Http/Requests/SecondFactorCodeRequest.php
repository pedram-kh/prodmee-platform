<?php

namespace App\Domain\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A code from the authenticator app (six digits), or a recovery code where allowed (P1-07, D5). */
final class SecondFactorCodeRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'code' => ['required_without:recoveryCode', 'nullable', 'string', 'regex:/^\s*\d{6}\s*$/'],
            'recoveryCode' => ['required_without:code', 'nullable', 'string', 'max:32'],
        ];
    }

    public function code(): ?string
    {
        return $this->filled('code') ? trim($this->string('code')->toString()) : null;
    }

    public function recoveryCode(): ?string
    {
        return $this->filled('recoveryCode') ? $this->string('recoveryCode')->toString() : null;
    }
}
