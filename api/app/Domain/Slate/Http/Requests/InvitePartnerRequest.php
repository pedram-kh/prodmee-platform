<?php

namespace App\Domain\Slate\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Invite a company to co-produce a project by its code (P2-02 half 2, D7): read or edit access.
 * CH-009 F11e: `setCoproduction`, the form's "Also set production type to Co-production" (ticked by
 * default there): applied only to a Proprietary project; never otherwise, never silently.
 */
final class InvitePartnerRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:30'],
            'access' => ['required', 'string', 'in:read,edit'],
            'setCoproduction' => ['sometimes', 'boolean'],
        ];
    }
}
