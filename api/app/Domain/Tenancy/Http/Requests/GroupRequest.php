<?php

namespace App\Domain\Tenancy\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A group's name (CH-008): 1–80 characters, trimmed; unique among the company's live groups (ManageGroups). */
final class GroupRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'min:1', 'max:80']];
    }
}
