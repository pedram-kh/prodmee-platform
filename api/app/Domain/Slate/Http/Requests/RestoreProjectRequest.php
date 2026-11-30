<?php

namespace App\Domain\Slate\Http\Requests;

use App\Domain\Slate\Services\SlateLists;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Restore an archived project (CH-007 F2): optionally onto another stage, the one its card was
 * dropped on from the board's Archived column. Without `stage` it returns to the stage it had.
 */
final class RestoreProjectRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'stage' => ['sometimes', 'nullable', 'string', Rule::in(app(SlateLists::class)->stages())],
        ];
    }
}
