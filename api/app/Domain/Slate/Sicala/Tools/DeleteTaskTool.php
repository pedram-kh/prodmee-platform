<?php

namespace App\Domain\Slate\Sicala\Tools;

use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolFailed;
use App\Domain\Sicala\Services\ToolRisk;
use App\Domain\Slate\Actions\ManageTasks;
use App\Domain\Slate\Models\Task;
use App\Domain\Slate\Services\TaskAccess;

/**
 * Propose deleting a task (CH-010 T8): its creator, owners and admins (P1 = A), as DELETE /tasks/{t}.
 * A proposal the person confirms (the prototype deleted without asking).
 */
final class DeleteTaskTool implements Tool
{
    public function __construct(private readonly TaskAccess $access, private readonly ManageTasks $manage) {}

    public function name(): string
    {
        return 'delete_task';
    }

    public function description(): string
    {
        return 'Propose deleting one task, by its id (from search_tasks). Only its creator, owners and admins may. The person sees the card and must confirm.';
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
        $task = $this->task($arguments);
        if ($task === null) {
            return 'not_found';
        }

        return $this->access->mayDelete($task) ? null : 'forbidden';
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        $task = $this->task($arguments);

        return $task === null ? [] : ['task' => $task->title];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $task = $this->task($arguments) ?? throw new ToolFailed('not_found');
        $this->manage->delete($task, $context->userId);

        return ['taskId' => $task->id, 'deleted' => true];
    }

    /** @param  array<string, mixed>  $arguments */
    private function task(array $arguments): ?Task
    {
        $id = $arguments['taskId'] ?? null;

        return is_string($id) && preg_match('/^[0-9a-f-]{36}$/i', $id) === 1 ? $this->access->visible(Task::query())->whereKey($id)->first() : null;
    }
}
