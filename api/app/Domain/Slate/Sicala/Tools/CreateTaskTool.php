<?php

namespace App\Domain\Slate\Sicala\Tools;

use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolRisk;
use App\Domain\Slate\Actions\ManageTasks;
use App\Domain\Slate\Http\Requests\TaskRequest;
use App\Domain\Slate\Models\Task;
use App\Domain\Slate\Services\ProjectAccess;
use App\Domain\Slate\Services\TaskAccess;
use App\Domain\Slate\Sicala\SlateTools;

/**
 * Propose a task (CH-010 T8): the same rules as POST /tasks (TaskRequest; the assignee must see the
 * project, K2; no new task on an archived project, P6) and the same action. The assignee defaults to
 * the person asking. A proposal the person confirms.
 */
final class CreateTaskTool implements Tool
{
    public function __construct(
        private readonly TaskAccess $access,
        private readonly ProjectAccess $projects,
        private readonly SlateTools $slate,
        private readonly ManageTasks $manage,
    ) {}

    public function name(): string
    {
        return 'create_task';
    }

    public function description(): string
    {
        return 'Propose a task: title (required), assigneeId (a person of the company, from list_team_members; default: the person asking), projectId (optional), dueOn (YYYY-MM-DD), priority (high, medium, low; default medium). '
            .'On a project the assignee must see that project. The person sees the card and must confirm.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['title'], 'properties' => [
            'title' => ['type' => 'string'],
            'description' => ['type' => 'string'],
            'assigneeId' => ['type' => 'string'],
            'projectId' => ['type' => 'string'],
            'dueOn' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
            'priority' => ['type' => 'string', 'enum' => Task::PRIORITIES],
        ]];
    }

    public function rules(): array
    {
        return array_diff_key(TaskRequest::rulesFor(true), ['status' => true]);
    }

    public function risk(): ToolRisk
    {
        return ToolRisk::Write;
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
        $projectId = is_string($arguments['projectId'] ?? null) ? $arguments['projectId'] : null;
        if ($projectId !== null) {
            $project = $this->projects->find($projectId);
            if ($project === null) {
                return 'not_found';
            }
            if ($project->trashed()) {
                return 'project_archived';
            }
        }
        $assignee = is_string($arguments['assigneeId'] ?? null) ? $arguments['assigneeId'] : $context->userId;

        return $this->access->assignable($projectId, $assignee) ? null : 'invalid_input:assigneeId';
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $locale = $this->slate->locale($context);
        $projectId = is_string($arguments['projectId'] ?? null) ? $arguments['projectId'] : null;
        $card = [
            'title' => is_string($arguments['title'] ?? null) ? trim($arguments['title']) : '',
            'assignee' => $this->slate->personName(is_string($arguments['assigneeId'] ?? null) ? $arguments['assigneeId'] : $context->userId),
        ];
        if ($projectId !== null) {
            $card['project'] = $this->projects->find($projectId)->title ?? SlateTools::EMPTY;
        }
        if (is_string($arguments['dueOn'] ?? null)) {
            $card['dueOn'] = $arguments['dueOn'];
        }
        $card['priority'] = SearchTasks::label('priority', is_string($arguments['priority'] ?? null) ? $arguments['priority'] : 'medium', $locale);

        return $card;
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $fields = TaskRequest::columnsFrom($arguments);
        $fields['assignee_id'] ??= $context->userId;
        $fields['title'] = (string) ($fields['title'] ?? '');
        /** @var array{title: string, description?: string|null, assignee_id?: string|null, project_id?: string|null, due_on?: string|null, priority?: string} $fields */
        $task = $this->slate->guard(fn () => $this->manage->create($fields, $context->userId));

        return ['taskId' => $task->id, 'title' => $task->title];
    }
}
