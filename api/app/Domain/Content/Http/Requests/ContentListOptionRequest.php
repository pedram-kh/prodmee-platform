<?php

namespace App\Domain\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * P4 run 3 (V4): a new format or genre, with both names. Names are trimmed, 1–60 characters.
 * ContentListChangeRequest renames or hides one.
 */
class ContentListOptionRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $merge = [];
        foreach (['nameEn', 'nameEs'] as $key) {
            if (is_string($this->input($key))) {
                $merge[$key] = preg_replace('/\s+/u', ' ', trim((string) $this->input($key)));
            }
        }
        $this->merge($merge);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', 'in:format,genre'],
            'nameEn' => ['required', 'string', 'min:1', 'max:60'],
            'nameEs' => ['required', 'string', 'min:1', 'max:60'],
        ];
    }

    public function kind(): string
    {
        return $this->string('kind')->toString();
    }

    public function nameEn(): ?string
    {
        $v = $this->validated('nameEn');

        return is_string($v) ? $v : null;
    }

    public function nameEs(): ?string
    {
        $v = $this->validated('nameEs');

        return is_string($v) ? $v : null;
    }
}
