<?php

namespace App\Domain\Content\Http\Requests;

use App\Domain\Content\Enums\DocumentKind;
use App\Domain\Content\Enums\MaterialVisibility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** P4: rename a material, change its kind, switch Public/Gated, or move it up or down. */
final class MaterialUpdateRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'min:1', 'max:120'],
            'kind' => ['sometimes', 'string', Rule::enum(DocumentKind::class)],
            'visibility' => ['sometimes', 'string', Rule::enum(MaterialVisibility::class)],
            'move' => ['sometimes', 'string', 'in:up,down'],
        ];
    }

    /** @return array{name?: string, kind?: string, visibility?: string, move?: string} */
    public function changes(): array
    {
        $out = [];
        foreach (['name', 'kind', 'visibility', 'move'] as $key) {
            if ($this->has($key)) {
                $out[$key] = $key === 'name' ? trim($this->string($key)->toString()) : $this->string($key)->toString();
            }
        }

        /** @var array{name?: string, kind?: string, visibility?: string, move?: string} */
        return $out;
    }
}
