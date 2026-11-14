<?php

namespace App\Domain\Sicala\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A company's own Anthropic key (P1-06, D10): write-only. */
final class SetApiKeyRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['key' => ['required', 'string', 'min:20', 'max:300', 'regex:/^sk-ant-[A-Za-z0-9_-]+$/']];
    }

    public function key(): string
    {
        return trim($this->string('key')->toString());
    }
}
