<?php

namespace App\Domain\Slate\Http\Requests;

use App\Domain\Slate\Services\SlateLists;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A stage move (P2-01, D4): the stage the person saw, and the one they want. */
final class MoveStageRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $stages = app(SlateLists::class)->stages();

        return [
            'from' => ['required', 'string', Rule::in($stages)],
            'to' => ['required', 'string', Rule::in($stages), 'different:from'],
        ];
    }
}
