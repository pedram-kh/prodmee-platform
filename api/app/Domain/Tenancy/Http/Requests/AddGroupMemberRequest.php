<?php

namespace App\Domain\Tenancy\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Put a person in a group: an active owner, admin or member of this company (G2, checked by ManageGroups). */
final class AddGroupMemberRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['membershipId' => ['required', 'string', 'uuid']];
    }
}
