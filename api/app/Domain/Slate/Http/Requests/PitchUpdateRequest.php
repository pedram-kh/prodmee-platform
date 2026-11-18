<?php

namespace App\Domain\Slate\Http\Requests;

use App\Domain\Slate\Models\Pitch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A change to a pitch (P2-04, QA12): its buyer, status, last contact date or next step; never its project. */
final class PitchUpdateRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'projectId' => ['prohibited'],
            'buyerId' => ['sometimes', 'uuid'],
            'status' => ['sometimes', 'string', Rule::in(Pitch::STATUSES)],
            'lastContactOn' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'nextStep' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
