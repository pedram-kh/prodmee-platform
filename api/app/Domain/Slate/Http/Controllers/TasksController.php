<?php

namespace App\Domain\Slate\Http\Controllers;

use App\Domain\Identity\Services\Accounts;
use App\Domain\Identity\Services\Profiles;
use App\Domain\Slate\Actions\ManageTasks;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Exceptions\TaskStatusConflict;
use App\Domain\Slate\Http\Requests\CommentRequest;
use App\Domain\Slate\Http\Requests\ListTasksRequest;
use App\Domain\Slate\Http\Requests\TaskRequest;
use App\Domain\Slate\Http\Requests\TaskStatusRequest;
use App\Domain\Slate\Http\Resources\TaskCommentResource;
use App\Domain\Slate\Http\Resources\TaskResource;
use App\Domain\Slate\Models\Task;
use App\Domain\Slate\Models\TaskComment;
use App\Domain\Slate\Services\ProjectAccess;
use App\Domain\Slate\Services\TaskAccess;
use App\Domain\Slate\Services\TaskViews;
use App\Domain\Tenancy\Services\Groups;
use App\Support\Api\Attributes\ApiErrors;
use App\Support\Time\PersonTime;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Tasks (CH-010 T2, T3): the company's own owners, admins and members only (an external, a partner
 * inside a grant: 403, T7). Who sees, changes, moves, comments and deletes: TaskAccess (P1 = A).
 * Overdue and "due within" are read in the signed-in person's time zone (P3).
 */
final class TasksController extends SlateController
{
    public function __construct(private readonly TaskAccess $access, private readonly TaskViews $views) {}

    /**
     * The tasks the person sees, filtered (T3a): not done first, then by due date, priority and title.
     * Done tasks are those completed within `doneWithin` days (30 by default). At most `limit` (100;
     * 300 at most); `meta.more` says whether there were more.
     */
    public function index(ListTasksRequest $request, Groups $groups): AnonymousResourceCollection
    {
        $this->internalOnly();
        $me = self::actorId($request);
        $zone = self::zone($request);
        $today = PersonTime::today($zone);
        $query = $this->access->visible(Task::query()->with('project'));
        if (($assignee = $request->filter('assignee')) !== null) {
            $query->assignedTo($assignee === 'me' ? $me : $assignee);
        }
        if (($project = $request->filter('project')) !== null) {
            $query->where('tasks.project_id', $project);
        }
        if (($group = $request->filter('group')) !== null) {
            $query->assignedToAny($groups->memberIds($group));
        }
        if (($status = $request->filter('status')) !== null) {
            $query->where('tasks.status', $status);
        }
        if ($request->flag('open') || $request->flag('overdue')) {
            $query->where('tasks.status', '!=', 'done');
        }
        if ($request->flag('overdue')) {
            $query->where('tasks.due_on', '<', $today);
        }
        if (($within = $request->filter('dueWithin')) !== null) {
            $query->whereNotNull('tasks.due_on')->where('tasks.due_on', '<=', PersonTime::now($zone)->addDays((int) $within)->toDateString());
        }
        $doneWithin = $request->integer('doneWithin', 30);
        $query->where(fn (Builder $q) => $q->where('tasks.status', '!=', 'done')->orWhere('tasks.completed_at', '>=', now()->subDays($doneWithin)));
        $limit = $request->integer('limit', 100);
        $rows = $query->orderByRaw("case when tasks.status = 'done' then 1 else 0 end")
            ->orderByRaw('tasks.due_on asc nulls last')
            ->orderByRaw("case tasks.priority when 'high' then 0 when 'medium' then 1 else 2 end")
            ->orderBy('tasks.title')->orderBy('tasks.id')
            ->limit($limit + 1)->get()->all();
        $more = count($rows) > $limit;
        $tasks = array_slice(array_values($rows), 0, $limit);

        return TaskResource::collection($this->views->of($tasks, $zone))->additional(['meta' => ['more' => $more]]);
    }

    /**
     * The signed-in person's own open tasks and how many are overdue (the menu's badge, K6): one
     * indexed query, loaded with the page and refreshed on the notifications poll (no new polling).
     */
    public function counts(Request $request): JsonResponse
    {
        $this->internalOnly();
        $row = $this->access->visible(Task::query())
            ->assignedTo(self::actorId($request))->where('tasks.status', '!=', 'done')
            ->selectRaw('count(*) as open, count(*) filter (where tasks.due_on < ?) as overdue', [PersonTime::today(self::zone($request))])
            ->first();
        $open = is_numeric($o = $row?->getAttribute('open')) ? (int) $o : 0;
        $overdue = is_numeric($d = $row?->getAttribute('overdue')) ? (int) $d : 0;

        return response()->json(['data' => ['open' => $open, 'overdue' => $overdue]]);
    }

    /**
     * Create a task (quick add: a title and, optionally, the column's status and the filter's person
     * or project, T3b). The assignee must see the project (K2); they are told.
     */
    #[ApiErrors(ProjectArchived::class)]
    public function store(TaskRequest $request, ManageTasks $manage): JsonResponse
    {
        $this->internalOnly();
        /** @var array{title: string, description?: string|null, project_id?: string|null, due_on?: string|null, priority?: string} $fields */
        $fields = TaskRequest::columnsFrom($request->all());
        if ($request->has('status')) {
            $fields['status'] = $request->string('status')->toString();
        }
        $task = $manage->create($fields, TaskRequest::assigneesFrom($request->all()) ?? [], self::actorId($request));

        return $this->one($task->refresh(), $request)->response()->setStatusCode(201);
    }

    public function show(Request $request, string $task): TaskResource
    {
        return $this->one($this->find($task), $request);
    }

    /** Change a task's fields (its creator, its assignee, owners and admins). */
    #[ApiErrors(ProjectArchived::class)]
    public function update(TaskRequest $request, string $task, ManageTasks $manage): TaskResource
    {
        $found = $this->find($task);
        if (! $this->access->mayEdit($found)) {
            throw new AuthorizationException;
        }
        $manage->update($found, TaskRequest::columnsFrom($request->all()), TaskRequest::assigneesFrom($request->all()), self::actorId($request));

        return $this->one($found->refresh(), $request);
    }

    /** Move a task to another status (anyone who sees it); 409 when it moved meanwhile. */
    #[ApiErrors(TaskStatusConflict::class)]
    public function status(TaskStatusRequest $request, string $task, ManageTasks $manage): TaskResource
    {
        $found = $this->find($task);
        $manage->move($found, $request->string('from')->toString(), $request->string('to')->toString(), self::actorId($request));

        return $this->one($found->refresh(), $request);
    }

    /** Delete a task (its creator, owners and admins). */
    public function destroy(Request $request, string $task, ManageTasks $manage): Response
    {
        $found = $this->find($task);
        if (! $this->access->mayDelete($found)) {
            throw new AuthorizationException;
        }
        $manage->delete($found, self::actorId($request));

        return response()->noContent();
    }

    /** A task's comments, oldest first. */
    public function comments(Request $request, string $task, Accounts $accounts, Profiles $profiles): AnonymousResourceCollection
    {
        $found = $this->find($task);
        $comments = TaskComment::query()->where('task_id', $found->id)->orderBy('created_at')->orderBy('id')->limit(200)->get()->all();

        return TaskCommentResource::collection($this->commentRows(array_values($comments), $accounts, $profiles));
    }

    /** Comment on a task (anyone who sees it); its assignee and creator are told (P4 = A). */
    public function comment(CommentRequest $request, string $task, ManageTasks $manage, Accounts $accounts, Profiles $profiles): JsonResponse
    {
        $found = $this->find($task);
        $comment = $manage->comment($found, $request->string('body')->toString(), self::actorId($request));

        return (new TaskCommentResource($this->commentRows([$comment], $accounts, $profiles)[0]))->response()->setStatusCode(201);
    }

    /** Delete a comment (its author, an owner or an admin). It is kept, hidden. */
    public function deleteComment(Request $request, string $task, string $comment, ManageTasks $manage): Response
    {
        $found = $this->find($task);
        $row = TaskComment::query()->where('task_id', $found->id)->whereKey($comment)->first() ?? throw new NotFoundHttpException;
        if ($row->author_id !== self::actorId($request) && ! app(ProjectAccess::class)->manages()) {
            throw new AuthorizationException;
        }
        $manage->deleteComment($found, $row, self::actorId($request));

        return response()->noContent();
    }

    private function one(Task $task, Request $request): TaskResource
    {
        $task->loadMissing('project');

        return new TaskResource($this->views->of([$task], self::zone($request))[0]);
    }

    /** A task the person sees, or 404 (another company's, a deleted one, one they do not see). */
    private function find(string $id): Task
    {
        $this->internalOnly();
        $task = preg_match('/^[0-9a-f-]{36}$/i', $id) === 1 ? $this->access->visible(Task::query())->whereKey($id)->first() : null;

        return $task ?? throw new NotFoundHttpException;
    }

    /** T7: never an external or a partner company's people inside a grant (403). */
    private function internalOnly(): void
    {
        if (! $this->access->internal()) {
            throw new AuthorizationException;
        }
    }

    /** The signed-in person's time zone (P3; Identity read through its service; null = UTC). */
    private static function zone(Request $request): ?string
    {
        $id = self::actorId($request);

        return app(Accounts::class)->timeZones([$id])[$id] ?? null;
    }

    /**
     * @param  list<TaskComment>  $comments
     * @return list<array{id: string, body: string, author: array{id: string, name: string, photo: array{sm: string, lg: string}|null}|null, createdAt: string, canDelete: bool}>
     */
    private function commentRows(array $comments, Accounts $accounts, Profiles $profiles): array
    {
        $ids = array_values(array_unique(array_filter(array_map(fn (TaskComment $c) => $c->author_id, $comments), 'is_string')));
        $names = $accounts->summaries($ids);
        $cards = $profiles->cards($ids);
        $manages = app(ProjectAccess::class)->manages();
        $actor = request()->user()?->getAuthIdentifier();

        return array_map(fn (TaskComment $c) => [
            'id' => $c->id,
            'body' => $c->body,
            'author' => $c->author_id !== null && isset($names[$c->author_id]) ? [
                'id' => $c->author_id,
                'name' => $names[$c->author_id]->name,
                'photo' => ($cards[$c->author_id] ?? null)?->photo?->toArray(),
            ] : null,
            'createdAt' => $c->created_at->toIso8601ZuluString(),
            'canDelete' => $c->author_id === $actor || $manages,
        ], $comments);
    }
}
