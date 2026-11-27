<?php

namespace App\Domain\Greenlight\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A person to seat on the greenlight committee (P3): an active owner, admin or member of the company. */
final class CommitteeMemberRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['userId' => ['required', 'uuid']];
    }
}
