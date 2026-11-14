<?php

namespace App\Domain\Sicala\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

/**
 * One page of a month's Sícala calls (Pedram's walk: Recent activity is paged). The month as in
 * UsageRequest; cursor pagination as everywhere else (04-API-DESIGN: `?cursor=&limit=`, max 100).
 */
final class UsageCallsRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'month' => ['sometimes', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'cursor' => ['sometimes', 'string', 'max:500'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function month(): Carbon
    {
        return UsageRequest::parseMonth($this->filled('month') ? $this->string('month')->toString() : null);
    }

    public function limit(): int
    {
        return $this->integer('limit', 20);
    }
}
