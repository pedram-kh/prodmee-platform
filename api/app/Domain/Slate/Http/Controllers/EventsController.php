<?php

namespace App\Domain\Slate\Http\Controllers;

use App\Domain\Identity\Services\Accounts;
use App\Domain\Slate\Actions\ManageEvents;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Http\Requests\EventInviteesRequest;
use App\Domain\Slate\Http\Requests\EventRequest;
use App\Domain\Slate\Http\Requests\ListEventsRequest;
use App\Domain\Slate\Http\Resources\EventResource;
use App\Domain\Slate\Http\Resources\TaskResource;
use App\Domain\Slate\Models\Event;
use App\Domain\Slate\Models\EventInvitee;
use App\Domain\Slate\Models\Task;
use App\Domain\Slate\Services\EventAccess;
use App\Domain\Slate\Services\EventViews;
use App\Domain\Slate\Services\TaskAccess;
use App\Domain\Slate\Services\TaskViews;
use App\Support\Api\Attributes\ApiErrors;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The calendar (CH-010 T4, T5): the company's own owners, admins and members only (403 for an
 * external or a partner, T7). Who sees and changes an event: EventAccess (P2 = A; K1: a personal
 * event is its creator's and its invitees' only). Days are read in the signed-in person's zone (P3).
 */
final class EventsController extends SlateController
{
    public function __construct(private readonly EventAccess $access, private readonly EventViews $views) {}

    /**
     * The events of a range (T5a; at most 500), the all-day ones first, then by start. With
     * `withTasks`, `tasks`: the open tasks the person sees that are due in the range (T5c; at most
     * 300), as on the Tasks page.
     */
    public function index(ListEventsRequest $request, TaskAccess $tasks, TaskViews $taskViews): AnonymousResourceCollection
    {
        $this->internalOnly();
        $me = self::actorId($request);
        $zone = self::zone($request) ?? 'UTC';
        $from = $request->string('from')->toString();
        $to = $request->string('to')->toString();
        $start = Carbon::parse($from, $zone)->startOfDay()->utc();
        $end = Carbon::parse($to, $zone)->addDay()->startOfDay()->utc();

        $query = $this->access->visible(Event::query()->with('project'))
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $d) => $d->where('events.all_day', true)->where('events.starts_on', '<=', $to)
                    ->whereRaw('coalesce(events.ends_on, events.starts_on) >= ?', [$from]))
                ->orWhere(fn (Builder $t) => $t->where('events.all_day', false)->where('events.starts_at', '<', $end)
                    ->where('events.ends_at', '>', $start)));
        if ($request->flag('mine')) {
            $query->where(fn (Builder $q) => $q->where('events.created_by', $me)
                ->orWhereIn('events.id', EventInvitee::query()->select('event_id')->where('user_id', $me)));
        }
        if (($project = $request->filter('project')) !== null) {
            $query->where('events.project_id', $project);
        }
        $events = $query->orderByDesc('events.all_day')->orderBy('events.starts_on')->orderBy('events.starts_at')
            ->orderBy('events.title')->orderBy('events.id')->limit(500)->get()->all();

        $due = [];
        if ($request->flag('withTasks')) {
            $taskQuery = $tasks->visible(Task::query()->with('project'))->where('tasks.status', '!=', 'done')
                ->whereBetween('tasks.due_on', [$from, $to]);
            if ($request->flag('mine')) {
                $taskQuery->where('tasks.assignee_id', $me);
            }
            if ($project !== null) {
                $taskQuery->where('tasks.project_id', $project);
            }
            $due = $taskQuery->orderBy('tasks.due_on')->orderBy('tasks.title')->limit(300)->get()->all();
        }

        return EventResource::collection($this->views->of(array_values($events)))
            ->additional(['tasks' => TaskResource::collection($taskViews->of(array_values($due), $zone))]);
    }

    /** Add an event (a personal one, or on a project the person may update and not archived, P2, P6). */
    #[ApiErrors(ProjectArchived::class)]
    public function store(EventRequest $request, ManageEvents $manage): JsonResponse
    {
        $this->internalOnly();
        // A project the person does not see (422) or an archived one (409): ManageEvents' check.
        $fields = EventRequest::columnsFrom($request->all());
        $event = $manage->create($fields, EventRequest::inviteesFrom($request->all()), self::actorId($request));

        return $this->one($event->refresh())->response()->setStatusCode(201);
    }

    public function show(Request $request, string $event): EventResource
    {
        return $this->one($this->find($event));
    }

    /** Change or move an event (a personal one: its creator; a project one: also owners and admins). */
    #[ApiErrors(ProjectArchived::class)]
    public function update(EventRequest $request, string $event, ManageEvents $manage): EventResource
    {
        $found = $this->find($event);
        if (! $this->access->mayChange($found)) {
            throw new AuthorizationException;
        }
        $changes = EventRequest::columnsFrom($request->all());
        $this->checkKind($found, $changes);
        $manage->update($found, $changes, self::actorId($request));

        return $this->one($found->refresh());
    }

    public function destroy(Request $request, string $event, ManageEvents $manage): Response
    {
        $found = $this->find($event);
        if (! $this->access->mayChange($found)) {
            throw new AuthorizationException;
        }
        $manage->delete($found, self::actorId($request));

        return response()->noContent();
    }

    /** Replace an event's invitees (T5d); the newly added are told (`event_invited`). */
    public function invitees(EventInviteesRequest $request, string $event, ManageEvents $manage): EventResource
    {
        $found = $this->find($event);
        if (! $this->access->mayChange($found)) {
            throw new AuthorizationException;
        }
        $manage->invite($found, EventRequest::inviteesFrom($request->all()), self::actorId($request));

        return $this->one($found->refresh());
    }

    private function one(Event $event): EventResource
    {
        $event->loadMissing('project');

        return new EventResource($this->views->of([$event])[0]);
    }

    /** An event the person sees, or 404 (another company's, a deleted one, a personal one not theirs). */
    private function find(string $id): Event
    {
        $this->internalOnly();
        $event = preg_match('/^[0-9a-f-]{36}$/i', $id) === 1 ? $this->access->visible(Event::query())->whereKey($id)->first() : null;

        return $event ?? throw new NotFoundHttpException;
    }

    /**
     * A change that keeps its kind must stay whole: a timed event keeps a start before its end; an
     * all-day one keeps its first day not after its last.
     *
     * @param  array<string, mixed>  $changes
     */
    private function checkKind(Event $event, array $changes): void
    {
        $allDay = array_key_exists('all_day', $changes) ? (bool) $changes['all_day'] : $event->all_day;
        $at = function (string $column) use ($changes, $event): ?Carbon {
            $value = array_key_exists($column, $changes) ? $changes[$column] : $event->getAttribute($column);

            return $value instanceof \DateTimeInterface ? Carbon::instance($value) : (is_string($value) ? Carbon::parse($value) : null);
        };
        [$startsOn, $endsOn, $startsAt, $endsAt] = [$at('starts_on'), $at('ends_on'), $at('starts_at'), $at('ends_at')];
        $ok = $allDay
            ? $startsOn !== null && ($endsOn === null || $endsOn->gte($startsOn))
            : $startsAt !== null && $endsAt !== null && $endsAt->gt($startsAt);
        if (! $ok) {
            throw ValidationException::withMessages([$allDay ? 'startsOn' : 'endsAt' => __('calendar.validation.bad_span')]);
        }
    }

    private function internalOnly(): void
    {
        if (! $this->access->internal()) {
            throw new AuthorizationException;
        }
    }

    /** The signed-in person's time zone (P3; null = UTC). */
    private static function zone(Request $request): ?string
    {
        $id = self::actorId($request);

        return app(Accounts::class)->timeZones([$id])[$id] ?? null;
    }
}
