<?php

namespace App\Domain\Content\Http\Requests;

use App\Domain\Content\Enums\DocumentKind;
use App\Domain\Content\Enums\MaterialVisibility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** P4: a material reached storage: its label, kind and visibility. */
final class MaterialConfirmRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:1', 'max:120'],
            'kind' => ['required', 'string', Rule::enum(DocumentKind::class)],
            'visibility' => ['required', 'string', Rule::enum(MaterialVisibility::class)],
        ];
    }

    /** @return array{name: string, kind: string, visibility: string} */
    public function meta(): array
    {
        return [
            'name' => trim($this->string('name')->toString()),
            'kind' => $this->string('kind')->toString(),
            'visibility' => $this->string('visibility')->toString(),
        ];
    }
}
