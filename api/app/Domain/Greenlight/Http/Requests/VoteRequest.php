<?php

namespace App\Domain\Greenlight\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A vote at the open stage (P3, T2): the round it is cast in and yes, no or abstain. */
final class VoteRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['round' => ['required', 'integer', 'min:1'], 'value' => ['required', 'string', 'in:yes,no,abstain']];
    }
}
