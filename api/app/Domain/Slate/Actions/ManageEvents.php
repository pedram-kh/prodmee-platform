<?php

namespace App\Domain\Slate\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Platform\Services\Notifications;
use App\Domain\Platform\Services\NotificationType;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Models\Event;
use App\Domain\Slate\Models\EventInvitee;
use App\Domain\Slate\Services\EventAccess;
use App\Domain\Slate\Services\ProjectAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Every change to an event (CH-010 T4, T5; who may: EventAccess). One transaction each:
 *
 * - A project event's changes are in the company's activity log (P5 = A); a personal event's never
 *   (K1: a person's own diary is not the company's record).
 * - Invitees are told once, when they are added (`event_invited`), never the actor.
 * - No new event on an archived project, and none moved into one (P6).
 */
final class ManageEvents
{
    public const COLUMNS = ['title', 'type', 'project_id', 'all_day', 'starts_on', 'ends_on', 'starts_at', 'ends_at'];

    public function __construct(
        private readonly EventAccess $events,
        private readonly ProjectAccess $projects,
        private readonly Activity $activity,
        private readonly Notifications $notifications,
    ) {}

    /**
     * @param  array<string, mixed>  $fields  columns of COLUMNS
     * @param  list<string>  $invitees  user ids
     */
    public function create(array $fields, array $invitees, string $actorId): Event
    {
        $projectId = is_string($fields['project_id'] ?? null) ? $fields['project_id'] : null;
        $this->checkProject($projectId);
        $this->checkInvitees($projectId, $invitees);

        return DB::transaction(function () use ($fields, $invitees, $actorId): Event {
            $event = Event::query()->create(array_intersect_key($fields, array_flip(self::COLUMNS)) + ['created_by' => $actorId]);
            if ($event->project_id !== null) {
                $this->activity->company(ActivityEvent::EventCreated, $actorId, 'event', $event->id);
            }
            $this->addInvitees($event, $invitees, $actorId);

            return $event;
        });
    }

    /** @param  array<string, mixed>  $changes  columns of COLUMNS */
    public function update(Event $event, array $changes, string $actorId): Event
    {
        $changes = array_intersect_key($changes, array_flip(self::COLUMNS));
        if (array_key_exists('project_id', $changes) && $changes['project_id'] !== $event->project_id) {
            $projectId = is_string($changes['project_id']) ? $changes['project_id'] : null;
            $this->checkProject($projectId);
            $this->checkInvitees($projectId, $this->inviteeIds($event));
        }

        return DB::transaction(function () use ($event, $changes, $actorId): Event {
            $wasProject = $event->project_id !== null;
            $event->fill($changes);
            if (! $event->isDirty()) {
                return $event;
            }
            $event->save();
            if ($wasProject || $event->project_id !== null) {
                $this->activity->company(ActivityEvent::EventUpdated, $actorId, 'event', $event->id);
            }

            return $event;
        });
    }

    public function delete(Event $event, string $actorId): void
    {
        DB::transaction(function () use ($event, $actorId): void {
            $event->delete();
            if ($event->project_id !== null) {
                $this->activity->company(ActivityEvent::EventDeleted, $actorId, 'event', $event->id);
            }
        });
    }

    /**
     * Replace the invitee list; the newly added are told.
     *
     * @param  list<string>  $invitees
     */
    public function invite(Event $event, array $invitees, string $actorId): Event
    {
        $this->checkInvitees($event->project_id, $invitees);

        return DB::transaction(function () use ($event, $invitees, $actorId): Event {
            $current = $this->inviteeIds($event);
            $removed = array_values(array_diff($current, $invitees));
            if ($removed !== []) {
                EventInvitee::query()->where('event_id', $event->id)->whereIn('user_id', $removed)->delete();
            }
            $added = $this->addInvitees($event, array_values(array_diff($invitees, $current)), $actorId);
            if ($event->project_id !== null && ($added !== [] || $removed !== [])) {
                $this->activity->company(ActivityEvent::EventInvited, $actorId, 'event', $event->id, ['count' => count($invitees)]);
            }

            return $event;
        });
    }

    /** @return list<string> */
    private function inviteeIds(Event $event): array
    {
        return array_values(array_map(fn (EventInvitee $i) => $i->user_id, EventInvitee::query()->where('event_id', $event->id)->get(['user_id'])->all()));
    }

    /**
     * @param  list<string>  $userIds
     * @return list<string> the ones added
     */
    private function addInvitees(Event $event, array $userIds, string $actorId): array
    {
        $added = [];
        foreach (array_values(array_unique($userIds)) as $userId) {
            EventInvitee::query()->create(['event_id' => $event->id, 'user_id' => $userId, 'invited_by' => $actorId]);
            $added[] = $userId;
            if ($userId !== $actorId) {
                $this->notifications->notify(NotificationType::EventInvited, $userId, $actorId, $event->company_id, ['event' => $event->id]);
            }
        }

        return $added;
    }

    private function checkProject(?string $projectId): void
    {
        if ($projectId === null) {
            return;
        }
        $project = $this->projects->find($projectId);
        if ($project === null) {
            throw ValidationException::withMessages(['projectId' => __('calendar.validation.project_not_found')]);
        }
        if ($project->trashed()) {
            throw new ProjectArchived;
        }
    }

    /** @param  list<string>  $invitees */
    private function checkInvitees(?string $projectId, array $invitees): void
    {
        foreach ($invitees as $i => $userId) {
            if (! $this->events->invitable($projectId, $userId)) {
                throw ValidationException::withMessages(["invitees.$i" => __('calendar.validation.invitee_cannot_see')]);
            }
        }
    }
}
