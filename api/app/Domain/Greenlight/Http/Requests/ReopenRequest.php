<?php

namespace App\Domain\Greenlight\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Reopen a greenlit committee vote (P3, T7): the round it reopens. */
final class ReopenRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['round' => ['required', 'integer', 'min:1']];
    }
}
