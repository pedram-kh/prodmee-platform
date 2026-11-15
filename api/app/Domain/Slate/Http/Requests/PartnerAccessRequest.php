<?php

namespace App\Domain\Slate\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Change a partner's access (P2-02 half 2, D8). */
final class PartnerAccessRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['access' => ['required', 'string', 'in:read,edit']];
    }
}
