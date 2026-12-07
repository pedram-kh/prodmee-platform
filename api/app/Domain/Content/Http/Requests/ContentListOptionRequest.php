<?php

namespace App\Domain\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * P4 run 3 (V4): a format or genre's names (both when adding; either when renaming) and, when
 * changing one, whether it is hidden. Names are trimmed, 1–60 characters.
 */
final class ContentListOptionRequest extends FormRequest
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
        $adding = $this->isMethod('post');

        return [
            'kind' => [$adding ? 'required' : 'prohibited', 'string', 'in:format,genre'],
            'nameEn' => [$adding ? 'required' : 'sometimes', 'string', 'min:1', 'max:60'],
            'nameEs' => [$adding ? 'required' : 'sometimes', 'string', 'min:1', 'max:60'],
            'hidden' => [$adding ? 'prohibited' : 'sometimes', 'boolean'],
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

    public function hidden(): ?bool
    {
        $v = $this->validated('hidden');

        return $v === null ? null : (bool) $v;
    }
}
