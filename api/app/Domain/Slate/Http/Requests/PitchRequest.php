<?php

namespace App\Domain\Slate\Http\Requests;

use App\Domain\Slate\Models\Pitch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A pitch (P2-04, QA12): a project and a buyer on create; a status, the last contact date, the next step. */
final class PitchRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $create = $this->isMethod('post');

        return [
            'projectId' => [$create ? 'required' : 'prohibited', 'uuid'],
            'buyerId' => [$create ? 'required' : 'sometimes', 'uuid'],
            'status' => ['sometimes', 'string', Rule::in(Pitch::STATUSES)],
            'lastContactOn' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'nextStep' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
