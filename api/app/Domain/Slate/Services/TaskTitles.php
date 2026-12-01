<?php

namespace App\Domain\Slate\Services;

use App\Domain\Slate\Models\Task;

/** Tasks' titles for the company's activity log (CH-010), deleted tasks included, read now. */
final class TaskTitles
{
    /**
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    public function of(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $titles = [];
        foreach (Task::query()->withTrashed()->whereIn('id', $ids)->get(['id', 'title']) as $task) {
            $titles[$task->id] = $task->title;
        }

        return $titles;
    }
}
