<?php

namespace App\Domain\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** P4 run 2 (P4 = A): asking for a story's gated materials needs the confidentiality note ticked. */
final class AccessRequestRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['acknowledged' => ['accepted']];
    }
}
