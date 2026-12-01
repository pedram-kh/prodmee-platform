<?php

namespace App\Domain\Slate\Sicala\Tools;

use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;
use App\Domain\Sicala\Services\ToolRisk;
use App\Domain\Slate\Actions\ManageTasks;
use App\Domain\Slate\Models\Task;
use App\Domain\Slate\Services\TaskAccess;
use App\Domain\Slate\Sicala\SlateTools;

/**
 * Propose marking a task done (CH-010 T8): anyone who sees it may move its status (P1 = A); the same
 * compare-and-set move as the board. A proposal the person confirms.
 */
final class CompleteTaskTool implements Tool
{
    public function __construct(private readonly TaskAccess $access, private readonly SlateTools $slate, private readonly ManageTasks $manage) {}

    public function name(): string
    {
        return 'complete_task';
    }

    public function description(): string
    {
        return 'Propose marking one task done, by its id (from search_tasks). The person sees the card and must confirm.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['taskId'], 'properties' => ['taskId' => ['type' => 'string']]];
    }

    public function rules(): array
    {
        return ['taskId' => ['required', 'string', 'max:36']];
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
        return $this->task($arguments) === null ? 'not_found' : null;
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $task = $this->task($arguments);

        return $task === null ? [] : ['task' => $task->title, 'status' => SlateTools::change(
            SearchTasks::label('status', $task->status, $this->slate->locale($context)),
            SearchTasks::label('status', 'done', $this->slate->locale($context)),
        )];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $task = $this->task($arguments) ?? throw new ToolFailed('not_found');
        $this->slate->guard(fn () => $this->manage->move($task, $task->status, 'done', $context->userId));

        return ['taskId' => $task->id, 'status' => 'done'];
    }

    /** @param  array<string, mixed>  $arguments */
    private function task(array $arguments): ?Task
    {
        $id = $arguments['taskId'] ?? null;

        return is_string($id) && preg_match('/^[0-9a-f-]{36}$/i', $id) === 1 ? $this->access->visible(Task::query())->whereKey($id)->first() : null;
    }
}
