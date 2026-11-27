<?php

namespace App\Domain\Greenlight\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A quadrant's score (strong, ok, weak, or none) and note (P3). */
final class QuadrantRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['score' => ['sometimes', 'nullable', 'string', 'in:strong,ok,weak'], 'note' => ['sometimes', 'nullable', 'string', 'max:5000']];
    }
}
