<?php

namespace App\Domain\Slate\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Put a group on a project: a live group of this company (checked by ManageProjectGroups). */
final class AddProjectGroupRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['groupId' => ['required', 'string', 'uuid']];
    }
}
