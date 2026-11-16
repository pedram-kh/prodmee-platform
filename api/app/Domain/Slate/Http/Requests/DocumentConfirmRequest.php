<?php

namespace App\Domain\Slate\Http\Requests;

use App\Domain\Slate\Models\ProjectDocument;
use Illuminate\Foundation\Http\FormRequest;

/** Confirming a document upload (P2-03): the collection it goes into and an optional label. */
final class DocumentConfirmRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'collection' => ['required', 'string', 'in:'.implode(',', ProjectDocument::COLLECTIONS)],
            'label' => ['sometimes', 'nullable', 'string', 'max:120'],
        ];
    }
}
