<?php

namespace App\Domain\Slate\Http\Requests;

use App\Domain\Slate\Models\Event;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Create (POST) or change (PATCH) an event (CH-010 T4, T5). All-day: `startsOn` (and `endsOn` for
 * several days), dates. Timed: `startsAt` and `endsAt`, instants with an offset (ISO 8601), stored
 * in UTC. On change, sending `allDay` switches the kind and needs the other kind's fields. Invitees
 * on create only (PUT /events/{event}/invitees changes them). Whether the project is the person's
 * to use and whether each invitee sees it: ManageEvents (422 on projectId, invitees.n).
 */
final class EventRequest extends FormRequest
{
    /** API name => column. */
    public const FIELDS = [
        'title' => 'title', 'type' => 'type', 'projectId' => 'project_id', 'allDay' => 'all_day',
        'startsOn' => 'starts_on', 'endsOn' => 'ends_on', 'startsAt' => 'starts_at', 'endsAt' => 'ends_at',
    ];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return self::rulesFor($this->isMethod('post'));
    }

    /**
     * Shared with Sícala's create_event.
     *
     * @return array<string, mixed>
     */
    public static function rulesFor(bool $creating): array
    {
        $need = $creating ? 'required' : 'sometimes';

        return [
            'title' => [$need, 'string', 'max:200', 'regex:/\S/'],
            'type' => ['sometimes', 'string', Rule::in(Event::TYPES)],
            'projectId' => ['sometimes', 'nullable', 'uuid'],
            'allDay' => [$need, 'boolean'],
            'startsOn' => ['required_if_accepted:allDay', 'nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2101-01-01'],
            'endsOn' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:startsOn', 'before:2101-01-01'],
            'startsAt' => ['required_if_declined:allDay', 'nullable', 'date', 'after_or_equal:2000-01-01', 'before:2101-01-01'],
            'endsAt' => ['required_if_declined:allDay', 'nullable', 'date', 'after:startsAt'],
            'invitees' => $creating ? ['sometimes', 'array', 'max:50'] : ['prohibited'],
            'invitees.*' => ['uuid', 'distinct'],
        ];
    }

    /** A span is at most 31 days (a timed event) or 366 days (all-day). */
    /** @return list<\Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $data = $this->all();
            if (is_string($data['startsAt'] ?? null) && is_string($data['endsAt'] ?? null)
                && strtotime($data['startsAt']) !== false && strtotime($data['endsAt']) !== false
                && Carbon::parse($data['startsAt'])->diffInDays(Carbon::parse($data['endsAt'])) > 31) {
                $validator->errors()->add('endsAt', __('calendar.validation.too_long'));
            }
            if (is_string($data['startsOn'] ?? null) && is_string($data['endsOn'] ?? null)
                && strtotime($data['startsOn']) !== false && strtotime($data['endsOn']) !== false
                && Carbon::parse($data['startsOn'])->diffInDays(Carbon::parse($data['endsOn'])) > 366) {
                $validator->errors()->add('endsOn', __('calendar.validation.too_long'));
            }
        }];
    }

    /**
     * The columns for the keys present. `allDay` decides the kind: the other kind's columns are set
     * null, so a switch never leaves both.
     *
     * @param  array<array-key, mixed>  $input
     * @return array<string, mixed>
     */
    public static function columnsFrom(array $input): array
    {
        $columns = [];
        foreach (self::FIELDS as $name => $column) {
            if (! array_key_exists($name, $input)) {
                continue;
            }
            $value = $input[$name];
            $columns[$column] = match ($column) {
                'all_day' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
                'starts_at', 'ends_at' => is_string($value) && trim($value) !== '' ? Carbon::parse($value)->utc() : null,
                default => is_string($value) && trim($value) !== '' ? trim($value) : null,
            };
        }
        if (array_key_exists('all_day', $columns)) {
            if ($columns['all_day'] === true) {
                $columns += ['ends_on' => null];
                $columns['starts_at'] = null;
                $columns['ends_at'] = null;
            } else {
                $columns['starts_on'] = null;
                $columns['ends_on'] = null;
            }
        }
        if (array_key_exists('type', $columns) && $columns['type'] === null) {
            $columns['type'] = 'other';
        }

        return $columns;
    }

    /**
     * @param  array<array-key, mixed>  $input
     * @return list<string>
     */
    public static function inviteesFrom(array $input): array
    {
        $list = $input['invitees'] ?? [];

        return is_array($list) ? array_values(array_unique(array_filter($list, 'is_string'))) : [];
    }
}
