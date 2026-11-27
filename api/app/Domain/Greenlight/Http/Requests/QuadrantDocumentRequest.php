<?php

namespace App\Domain\Greenlight\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** An upload into the project's greenlight collection (its id, as the upload answered), to attach to a quadrant (P6 = A). */
final class QuadrantDocumentRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['uploadId' => ['required', 'uuid']];
    }
}
