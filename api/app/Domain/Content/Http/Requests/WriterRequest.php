<?php

namespace App\Domain\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** P4: become a writer (penName required) or change the persona (any field). */
final class WriterRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['penName', 'representation'] as $key) {
            $value = $this->input($key);
            if (is_string($value)) {
                $value = trim($value);
                $this->merge([$key => $key === 'representation' && $value === '' ? null : $value]);
            }
        }
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $creating = $this->isMethod('post');

        return [
            'penName' => [$creating ? 'required' : 'sometimes', 'string', 'min:1', 'max:80'],
            'representation' => ['sometimes', 'nullable', 'string', 'max:200'],
            'status' => $creating ? ['prohibited'] : ['sometimes', 'string', 'in:active,paused'],
        ];
    }
}
