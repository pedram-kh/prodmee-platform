<?php

namespace App\Domain\Slate\Http\Requests;

use App\Domain\Slate\Models\Task;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create (POST) or change (PATCH) a task (CH-010 T2). On create the title is required; the status
 * may be given (quick add in a column, T3b); on change the status is refused (the move does it).
 * Whether the assignee may see the project, and whether the project is the person's to use, is
 * ManageTasks' check (422 on assigneeId, projectId).
 */
final class TaskRequest extends FormRequest
{
    /** API name => column. */
    public const FIELDS = [
        'title' => 'title', 'description' => 'description', 'assigneeId' => 'assignee_id',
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
            'assigneeId' => ['sometimes', 'nullable', 'uuid'],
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
}
