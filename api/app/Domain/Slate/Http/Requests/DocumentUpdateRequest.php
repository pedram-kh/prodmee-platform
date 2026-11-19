<?php

namespace App\Domain\Slate\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A document's label (P2-03), or a move up or down in its collection (P14 = A). */
final class DocumentUpdateRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'label' => ['sometimes', 'nullable', 'string', 'max:120'],
            'move' => ['sometimes', 'string', 'in:up,down'],
            // P2-05 (DB-4): a shooting plan pinned as current, or unpinned.
            'pinned' => ['sometimes', 'boolean'],
        ];
    }
}
