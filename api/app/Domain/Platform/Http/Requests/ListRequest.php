<?php

namespace App\Domain\Platform\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Cursor pagination (04-API-DESIGN: `?cursor=&limit=`, max 100). */
final class ListRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'cursor' => ['sometimes', 'string', 'max:500'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function limit(): int
    {
        return $this->integer('limit', 50);
    }
}
