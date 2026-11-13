<?php

namespace App\Domain\Tenancy\Http\Requests;

use App\Domain\Platform\Services\ActivityEvent;
use Illuminate\Foundation\Http\FormRequest;

/** Company activity filters and paging (P1-05, D4): an event code, a person, a cursor, a limit. */
final class ActivityListRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'event' => ['sometimes', 'string', 'in:'.implode(',', ActivityEvent::codesFor('company'))],
            'actor' => ['sometimes', 'string', 'uuid'],
            'cursor' => ['sometimes', 'string', 'max:500'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function limit(): int
    {
        return $this->integer('limit', 50);
    }

    public function filter(string $key): ?string
    {
        $value = $this->validated($key);

        return is_string($value) ? $value : null;
    }
}
