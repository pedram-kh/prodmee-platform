<?php

namespace App\Domain\Slate\Services;

use App\Domain\Identity\Services\Accounts;
use App\Domain\Identity\Services\Profiles;
use App\Domain\Slate\Http\Resources\TaskView;
use App\Domain\Slate\Models\Task;
use App\Domain\Slate\Models\TaskComment;
use App\Support\Tenancy\CurrentCompany;
use App\Support\Time\PersonTime;
use Illuminate\Database\Eloquent\Collection;

/** Tasks as the current person sees them (CH-010), in a fixed number of queries. */
final class TaskViews
{
    public function __construct(
        private readonly TaskAccess $access,
        private readonly ProjectAccess $projects,
        private readonly Accounts $accounts,
        private readonly Profiles $profiles,
        private readonly CurrentCompany $current,
    ) {}

    /**
     * @param  list<Task>  $tasks
     * @return list<TaskView>
     */
    public function of(array $tasks, ?string $timeZone): array
    {
        if ($tasks === []) {
            return [];
        }
        (new Collection($tasks))->loadMissing('assignees');
        $ids = array_values(array_unique(array_filter(array_merge(
            ...array_map(fn (Task $t) => $t->assigneeIds(), $tasks),
            ...[array_map(fn (Task $t) => $t->created_by, $tasks)],
        ), 'is_string')));
        $names = $this->accounts->summaries($ids);
        $cards = $this->profiles->cards($ids);
        $person = function (?string $id) use ($names, $cards): ?array {
            if ($id === null || ! isset($names[$id])) {
                return null;
            }

            return ['id' => $id, 'name' => $names[$id]->name, 'photo' => ($cards[$id] ?? null)?->photo?->toArray()];
        };
        $sees = $this->access->assigneesSee($tasks);
        $counts = [];
        foreach (TaskComment::query()->whereIn('task_id', array_map(fn (Task $t) => $t->id, $tasks))
            ->groupBy('task_id')->selectRaw('task_id, count(*) as n')->pluck('n', 'task_id')->all() as $taskId => $n) {
            $counts[(string) $taskId] = is_numeric($n) ? (int) $n : 0;
        }
        $today = PersonTime::today($timeZone);
        $me = $this->current->userId();
        $manages = $this->projects->manages();

        return array_map(function (Task $t) use ($person, $sees, $counts, $today, $me, $manages): TaskView {
            $people = $t->assigneeIds();
            $mayEdit = $t->created_by === $me || in_array($me, $people, true) || $manages;
            $assignees = [];
            foreach ($people as $userId) {
                $p = $person($userId);
                if ($p !== null) {
                    $assignees[] = $p + ['hasAccess' => $sees[$t->id][$userId] ?? false];
                }
            }

            return new TaskView(
                $t,
                $assignees,
                $person($t->created_by),
                $counts[$t->id] ?? 0,
                $t->status !== 'done' && $t->due_on !== null && $t->due_on->toDateString() < $today,
                ['update' => $mayEdit, 'move' => true, 'comment' => true, 'delete' => $t->created_by === $me || $manages],
            );
        }, $tasks);
    }
}
