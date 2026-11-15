<?php

namespace App\Domain\Slate\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Add (POST: name) or change (PATCH: name, hidden) a company's own format or genre (C7). */
final class ProjectOptionRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $creating = $this->isMethod('post');

        return [
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:60', 'regex:/\S/'],
            'hidden' => ['sometimes', 'boolean'],
        ];
    }

    public function name(): ?string
    {
        return $this->has('name') ? trim($this->string('name')->toString()) : null;
    }

    public function hidden(): ?bool
    {
        return $this->has('hidden') ? $this->boolean('hidden') : null;
    }
}
