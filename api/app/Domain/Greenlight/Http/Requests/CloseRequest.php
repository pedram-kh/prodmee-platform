<?php

namespace App\Domain\Greenlight\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Close a stage's vote now (P3, T4): the stage and round it closes. */
final class CloseRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['stage' => ['required', 'string', 'in:initial,gutcheck,quadrant,committee'], 'round' => ['required', 'integer', 'min:1']];
    }
}
