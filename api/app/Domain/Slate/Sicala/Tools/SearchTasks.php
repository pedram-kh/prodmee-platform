<?php

namespace App\Domain\Slate\Sicala\Tools;

use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolRisk;
use App\Domain\Slate\Models\Task;
use App\Domain\Slate\Services\TaskAccess;
use App\Domain\Slate\Sicala\SlateTools;
use App\Support\Time\PersonTime;

/**
 * "What is on my plate this week" (CH-010 T8): the tasks the person sees, through TaskAccess (the
 * routes' rule), filtered. Labels, not codes; overdue in the person's time zone (P3). Never for an
 * external or a partner (T7).
 */
final class SearchTasks implements Tool
{
    public function __construct(private readonly TaskAccess $access, private readonly SlateTools $slate) {}

    public function name(): string
    {
        return 'search_tasks';
    }

    public function description(): string
    {
        return 'Find tasks the person can see. By default their own open tasks. Filters: mine (true by default: tasks the person is one of the assignees of), overdue, dueWithinDays (from today), projectId, status (todo, in_progress, review, done). '
            .'Returns id, title, status, priority, dueOn (YYYY-MM-DD), overdue, project and the names of the assignees. Use the ids with complete_task or delete_task.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'properties' => [
            'mine' => ['type' => 'boolean', 'description' => 'Only tasks assigned to the person (default true)'],
            'overdue' => ['type' => 'boolean'],
            'dueWithinDays' => ['type' => 'integer', 'description' => 'From today, 0 to 60'],
            'projectId' => ['type' => 'string'],
            'status' => ['type' => 'string', 'enum' => Task::STATUSES],
            'limit' => ['type' => 'integer', 'description' => '1 to 50'],
        ]];
    }

    public function rules(): array
    {
        return [
            'mine' => ['sometimes', 'boolean'],
            'overdue' => ['sometimes', 'boolean'],
            'dueWithinDays' => ['sometimes', 'integer', 'min:0', 'max:60'],
            'projectId' => ['sometimes', 'nullable', 'uuid'],
            'status' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', Task::STATUSES)],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }

    public function risk(): ToolRisk
    {
        return ToolRisk::Read;
    }

    public function doors(): array
    {
        return ['company'];
    }

    public function allowed(ToolContext $context): bool
    {
        return in_array($context->role, ['owner', 'admin', 'member'], true) && $this->access->internal();
    }

    public function authorize(array $arguments, ToolContext $context): ?string
    {
        return null;
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        return [];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $zone = $this->slate->timeZone($context);
        $today = PersonTime::today($zone);
        $locale = $this->slate->locale($context);
        $query = $this->access->visible(Task::query()->with(['project', 'assignees']));
        if (($arguments['mine'] ?? true) !== false) {
            $query->assignedTo($context->userId);
        }
        if (is_string($arguments['projectId'] ?? null)) {
            $query->where('project_id', $arguments['projectId']);
        }
        if (is_string($arguments['status'] ?? null)) {
            $query->where('status', $arguments['status']);
        } else {
            $query->where('status', '!=', 'done');
        }
        if (($arguments['overdue'] ?? false) === true) {
            $query->where('status', '!=', 'done')->where('due_on', '<', $today);
        }
        if (is_int($arguments['dueWithinDays'] ?? null)) {
            $query->whereNotNull('due_on')->where('due_on', '<=', PersonTime::now($zone)->addDays($arguments['dueWithinDays'])->toDateString());
        }
        $tasks = $query->orderByRaw('due_on asc nulls last')->orderBy('title')->limit(is_int($arguments['limit'] ?? null) ? $arguments['limit'] : 20)->get();

        return ['tasks' => array_values(array_map(fn (Task $t) => [
            'id' => $t->id,
            'title' => $t->title,
            'status' => self::label('status', $t->status, $locale),
            'priority' => self::label('priority', $t->priority, $locale),
            'dueOn' => $t->due_on?->toDateString(),
            'overdue' => $t->status !== 'done' && $t->due_on !== null && $t->due_on->toDateString() < $today,
            'project' => $t->project?->title,
            'assignees' => array_map(fn (string $id) => $this->slate->personName($id), $t->assigneeIds()),
        ], $tasks->all())), 'today' => $today];
    }

    public static function label(string $kind, string $code, string $locale): string
    {
        $label = __("tasks.$kind.$code", [], $locale);

        return is_string($label) ? $label : $code;
    }
}
