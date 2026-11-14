<?php

namespace App\Domain\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Search and cursor pagination for the console's lists (04-API-DESIGN: `?cursor=&limit=`, max 100). */
final class AdminListRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'query' => ['sometimes', 'nullable', 'string', 'max:120'],
            'event' => ['sometimes', 'nullable', 'string', 'max:64'],
            'cursor' => ['sometimes', 'string', 'max:500'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function filter(string $key): ?string
    {
        return $this->filled($key) ? $this->string($key)->toString() : null;
    }

    public function limit(): int
    {
        return $this->integer('limit', 50);
    }
}
