<?php

namespace App\Domain\Greenlight\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Reconsider a pipeline not approved at a stage (P3, T8): the stage and round. */
final class ReconsiderRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['stage' => ['required', 'string', 'in:initial,gutcheck,quadrant,committee'], 'round' => ['required', 'integer', 'min:1']];
    }
}
