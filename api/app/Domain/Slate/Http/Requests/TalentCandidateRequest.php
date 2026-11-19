<?php

namespace App\Domain\Slate\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A new name on the talent shortlist (P2-05): its category and name; a role, a note and a status optionally. */
final class TalentCandidateRequest extends FormRequest
{
    public const STATUSES = ['potential', 'contacted', 'interested', 'attached', 'passed'];

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'category' => ['required', 'string', 'in:director,cast,producer'],
            'name' => ['required', 'string', 'max:160', 'regex:/\S/'],
            'role' => ['sometimes', 'nullable', 'string', 'max:120'],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'status' => ['sometimes', 'string', 'in:'.implode(',', self::STATUSES)],
        ];
    }
}
