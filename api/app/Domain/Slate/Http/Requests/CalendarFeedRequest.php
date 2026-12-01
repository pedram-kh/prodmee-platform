<?php

namespace App\Domain\Slate\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Make or replace (POST), or change (PATCH), the person's subscribe link (CH-010 T6d). */
final class CalendarFeedRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['includeTasks' => [$this->isMethod('patch') ? 'required' : 'sometimes', 'boolean']];
    }
}
