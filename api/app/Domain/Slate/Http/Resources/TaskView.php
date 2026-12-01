<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Slate\Models\Task;

/**
 * A task as one person sees it (CH-010): who it is assigned to and who made it (shown names and
 * photos, never an email), whether its assignee still sees it (K2), its comment count, what the
 * person may do.
 *
 * @phpstan-type Person array{id: string, name: string, photo: array{sm: string, lg: string}|null}
 */
final readonly class TaskView
{
    /**
     * @param  array{id: string, name: string, photo: array{sm: string, lg: string}|null}|null  $assignee
     * @param  array{id: string, name: string, photo: array{sm: string, lg: string}|null}|null  $createdBy
     * @param  array{update: bool, move: bool, comment: bool, delete: bool}  $can
     */
    public function __construct(
        public Task $task,
        public ?array $assignee,
        public ?bool $assigneeHasAccess,
        public ?array $createdBy,
        public int $commentCount,
        public bool $overdue,
        public array $can,
    ) {}
}
