<?php

namespace App\Domain\Slate\Http\Requests;

use App\Domain\Slate\Models\Task;
use App\Domain\Slate\Services\ProjectAccess;
use App\Domain\Tenancy\Services\Groups;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The tasks list and board (CH-010 T2, T3a): `assignee` (a person's id, or `me`), `project`, `group`
 * (the tasks of its people; a member may use only their own groups, as the board, CH-008 P6),
 * `overdue` (due before today in the person's time zone, not done), `open` (not done), `status`,
 * `dueWithin` (days from today, the person's zone; Home's block), `doneWithin` (done tasks kept, in
 * days; default 30), `limit` (at most 300).
 */
final class ListTasksRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'filter' => ['sometimes', 'array:assignee,project,group,overdue,open,status,dueWithin'],
            'filter.assignee' => ['sometimes', 'string', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($value !== 'me' && (! is_string($value) || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) !== 1)) {
                    $fail(__('validation.uuid', ['attribute' => $attribute]));
                }
            }],
            'filter.project' => ['sometimes', 'uuid'],
            'filter.group' => ['sometimes', 'string', 'uuid', function (string $attribute, mixed $value, \Closure $fail): void {
                $groups = app(Groups::class);
                $userId = app(CurrentCompany::class)->userId();
                $allowed = is_string($value) && $groups->live($value) !== null
                    && (app(ProjectAccess::class)->manages() || ($userId !== null && in_array($value, $groups->idsOf($userId), true)));
                if (! $allowed) {
                    $fail(__('groups.validation.not_found'));
                }
            }],
            'filter.overdue' => ['sometimes', 'string', 'in:true,false,1,0'],
            'filter.open' => ['sometimes', 'string', 'in:true,false,1,0'],
            'filter.status' => ['sometimes', 'string', Rule::in(Task::STATUSES)],
            'filter.dueWithin' => ['sometimes', 'integer', 'min:0', 'max:60'],
            'doneWithin' => ['sometimes', 'integer', 'min:0', 'max:3650'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:300'],
        ];
    }

    public function filter(string $name): ?string
    {
        $value = $this->input("filter.$name");

        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }

    public function flag(string $name): bool
    {
        return in_array($this->filter($name), ['true', '1'], true);
    }
}
