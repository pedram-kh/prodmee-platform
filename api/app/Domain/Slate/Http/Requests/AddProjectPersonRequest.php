<?php

namespace App\Domain\Slate\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Put a person on a project: an active membership of this company (checked by ManageProjectPeople). */
final class AddProjectPersonRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['membershipId' => ['required', 'string', 'uuid']];
    }
}
