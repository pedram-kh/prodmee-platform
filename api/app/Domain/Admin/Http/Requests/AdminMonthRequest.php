<?php

namespace App\Domain\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

/** A month, YYYY-MM (default: this month, UTC), for the console's usage (P1-07, D4). */
final class AdminMonthRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['month' => ['sometimes', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/']];
    }

    public function month(): Carbon
    {
        $month = $this->filled('month') ? $this->string('month')->toString() : null;

        return $month !== null
            ? (Carbon::createFromFormat('Y-m-d H:i:s', $month.'-01 00:00:00', 'UTC') ?: now()->utc()->startOfMonth())
            : now()->utc()->startOfMonth();
    }
}
