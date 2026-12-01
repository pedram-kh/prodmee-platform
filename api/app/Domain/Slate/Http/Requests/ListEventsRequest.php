<?php

namespace App\Domain\Slate\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

/**
 * A range of the calendar (CH-010 T5a): `from` and `to` are calendar days in the signed-in person's
 * time zone (both included; at most 62 days, a month view with its spill). Filters: `mine` (events
 * I made or am invited to), `project`. `withTasks`: the due dates of the tasks I see in the range
 * (T5c; with `mine`, mine; with `project`, the project's), open ones only.
 */
final class ListEventsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before:2101-01-01'],
            'filter' => ['sometimes', 'array:mine,project'],
            'filter.mine' => ['sometimes', 'string', 'in:true,false,1,0'],
            'filter.project' => ['sometimes', 'uuid'],
            'withTasks' => ['sometimes', 'string', 'in:true,false,1,0'],
        ];
    }

    /** @return list<\Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $from = $this->input('from');
            $to = $this->input('to');
            if (is_string($from) && is_string($to) && strtotime($from) !== false && strtotime($to) !== false
                && Carbon::parse($from)->diffInDays(Carbon::parse($to)) > 62) {
                $validator->errors()->add('to', __('calendar.validation.range_too_long'));
            }
        }];
    }

    public function filter(string $name): ?string
    {
        $value = $this->input("filter.$name");

        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }

    public function flag(string $name): bool
    {
        $value = $name === 'withTasks' ? $this->input('withTasks') : $this->filter($name);

        return in_array(is_scalar($value) ? (string) $value : null, ['true', '1'], true);
    }
}
