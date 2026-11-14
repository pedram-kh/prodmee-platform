<?php

namespace App\Domain\Sicala\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

/** A month of Sícala usage, YYYY-MM (default: this month, UTC). */
final class UsageRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['month' => ['sometimes', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/']];
    }

    public function month(): Carbon
    {
        return self::parseMonth($this->filled('month') ? $this->string('month')->toString() : null);
    }

    /** A validated YYYY-MM as the first instant of that month (UTC); this month when absent. */
    public static function parseMonth(?string $month): Carbon
    {
        return $month !== null
            ? Carbon::createFromFormat('Y-m-d H:i:s', $month.'-01 00:00:00', 'UTC') ?: now()->utc()->startOfMonth()
            : now()->utc()->startOfMonth();
    }
}
