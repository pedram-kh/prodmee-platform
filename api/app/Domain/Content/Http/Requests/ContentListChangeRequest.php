<?php

namespace App\Domain\Content\Http\Requests;

/**
 * P4 run 3 (V4): rename a format or genre (either name, or both), or hide or show it. Names are
 * trimmed, 1–60 characters.
 */
final class ContentListChangeRequest extends ContentListOptionRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'kind' => ['prohibited'],
            'nameEn' => ['sometimes', 'string', 'min:1', 'max:60'],
            'nameEs' => ['sometimes', 'string', 'min:1', 'max:60'],
            'hidden' => ['sometimes', 'boolean'],
        ];
    }

    public function hidden(): ?bool
    {
        $v = $this->validated('hidden');

        return $v === null ? null : (bool) $v;
    }
}
