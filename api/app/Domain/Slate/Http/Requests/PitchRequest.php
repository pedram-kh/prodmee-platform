<?php

namespace App\Domain\Slate\Http\Requests;

use App\Domain\Slate\Models\Pitch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A new pitch (P2-04, QA12): a project and a buyer; optionally the status, the last contact date, the next step. */
final class PitchRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'projectId' => ['required', 'uuid'],
            'buyerId' => ['required', 'uuid'],
            'status' => ['sometimes', 'string', Rule::in(Pitch::STATUSES)],
            'lastContactOn' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'nextStep' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
