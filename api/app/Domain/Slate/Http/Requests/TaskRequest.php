<?php

namespace App\Domain\Slate\Http\Requests;

use App\Domain\Slate\Models\Task;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create (POST) or change (PATCH) a task (CH-010 T2). Its people are `assigneeIds` (CH-011 X3: one or
 * more of the company's people; sent in full on change, or left out to keep them). On create the title is required; the status
 * may be given (quick add in a column, T3b); on change the status is refused (the move does it).
 * Whether the assignee may see the project, and whether the project is the person's to use, is
 * ManageTasks' check (422 on assigneeIds.n, projectId).
 */
final class TaskRequest extends FormRequest
{
    /** API name => column. */
    public const FIELDS = [
        'title' => 'title', 'description' => 'description',
        'projectId' => 'project_id', 'dueOn' => 'due_on', 'priority' => 'priority',
    ];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return self::rulesFor($this->isMethod('post'));
    }

    /**
     * Shared with Sícala's create_task (the same validation).
     *
     * @return array<string, mixed>
     */
    public static function rulesFor(bool $creating): array
    {
        return [
            'title' => [$creating ? 'required' : 'sometimes', 'string', 'max:200', 'regex:/\S/'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'assigneeIds' => ['sometimes', 'array', 'max:'.Task::MAX_ASSIGNEES],
            'assigneeIds.*' => ['uuid', 'distinct'],
            'projectId' => ['sometimes', 'nullable', 'uuid'],
            'dueOn' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'priority' => ['sometimes', 'string', Rule::in(Task::PRIORITIES)],
            'status' => $creating ? ['sometimes', 'string', Rule::in(Task::STATUSES)] : ['prohibited'],
        ];
    }

    /**
     * The columns for the keys present (trimmed; empty text is null).
     *
     * @param  array<array-key, mixed>  $input
     * @return array<string, string|null>
     */
    public static function columnsFrom(array $input): array
    {
        $columns = [];
        foreach (self::FIELDS as $name => $column) {
            if (array_key_exists($name, $input)) {
                $value = $input[$name];
                $columns[$column] = is_string($value) && trim($value) !== '' ? trim($value) : null;
            }
        }

        return $columns;
    }

    /**
     * The people sent (`assigneeIds`), or null when the key is absent (on change: keep them).
     *
     * @param  array<array-key, mixed>  $input
     * @return list<string>|null
     */
    public static function assigneesFrom(array $input): ?array
    {
        if (! array_key_exists('assigneeIds', $input)) {
            return null;
        }
        $list = $input['assigneeIds'];

        return is_array($list) ? array_values(array_unique(array_filter($list, 'is_string'))) : [];
    }
}
