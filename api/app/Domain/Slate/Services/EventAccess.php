<?php

namespace App\Domain\Slate\Services;

use App\Domain\Slate\Models\Event;
use App\Domain\Slate\Models\EventInvitee;
use App\Domain\Slate\Models\Project;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who sees and who changes an event (CH-010 T4, T5; plan P2 = A; K1). The one rule, used by the
 * routes, the tasks-and-events range, Sícala's tools and (part C) the subscribe link:
 *
 * - Only the company's own owners, admins and members (never an external or a partner, T7).
 * - **A personal event** (no project) is seen by its creator and its invitees only: not by owners,
 *   not by admins (K1). Only its creator changes or deletes it.
 * - **A project event** is seen by whoever sees the project (`ProjectAccess`, groups included;
 *   archived projects too, P6) and by its invitees. Added by whoever may update the project (P2);
 *   changed, moved or deleted by its creator, owners and admins.
 * - Invitees of a project event are people who see the project (`TaskAccess::assignable`, the same
 *   rule as an assignee, K2); of a personal event, any owner, admin or member.
 */
final class EventAccess
{
    public function __construct(
        private readonly CurrentCompany $current,
        private readonly ProjectAccess $projects,
        private readonly TaskAccess $tasks,
    ) {}

    public function internal(): bool
    {
        return $this->tasks->internal();
    }

    /**
     * Limit an event query to the events the current person sees.
     *
     * @param  Builder<Event>  $query
     * @return Builder<Event>
     */
    public function visible(Builder $query): Builder
    {
        $me = $this->current->userId();
        if (! $this->internal() || $me === null) {
            return $query->whereRaw('false');
        }
        $invited = EventInvitee::query()->select('event_invitees.event_id')
            ->where('event_invitees.user_id', $me);

        return $query->where(function (Builder $q) use ($me, $invited): void {
            $q->where(fn (Builder $personal) => $personal->whereNull('events.project_id')->where('events.created_by', $me))
                ->orWhereIn('events.id', $invited);
            if ($this->projects->manages()) {
                $q->orWhereNotNull('events.project_id');
            } else {
                $q->orWhereIn('events.project_id', $this->projects->visible(Project::query()->withTrashed())->select('projects.id'));
            }
        });
    }

    public function sees(Event $event): bool
    {
        return $event->company_id === $this->current->id()
            && $this->visible(Event::query())->whereKey($event->id)->exists();
    }

    /** Change, move or delete: a personal event its creator only (K1); a project event also owners and admins. */
    public function mayChange(Event $event): bool
    {
        if (! $this->sees($event)) {
            return false;
        }
        $mine = $event->created_by === $this->current->userId();

        return $event->project_id === null ? $mine : ($mine || $this->projects->manages());
    }

    /** Whether the person may add an event to this project (or a personal one): P2, P6. */
    public function mayAddTo(?string $projectId): bool
    {
        if (! $this->internal()) {
            return false;
        }
        if ($projectId === null) {
            return true;
        }
        $project = $this->projects->find($projectId);

        return $project !== null && ! $project->trashed();
    }

    /** Whether this person may be invited to an event on this project (or a personal one). */
    public function invitable(?string $projectId, string $userId): bool
    {
        return $this->tasks->assignable($projectId, $userId);
    }
}
