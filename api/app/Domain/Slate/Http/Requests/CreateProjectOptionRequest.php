<?php

namespace App\Domain\Slate\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Add a company's own format or genre (C7): a name of 1 to 60 characters. */
final class CreateProjectOptionRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:60', 'regex:/\S/']];
    }

    public function name(): string
    {
        return trim($this->string('name')->toString());
    }
}
