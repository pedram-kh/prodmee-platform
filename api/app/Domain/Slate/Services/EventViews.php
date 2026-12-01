<?php

namespace App\Domain\Slate\Services;

use App\Domain\Identity\Services\Accounts;
use App\Domain\Identity\Services\Profiles;
use App\Domain\Slate\Http\Resources\EventView;
use App\Domain\Slate\Models\Event;
use App\Domain\Slate\Models\EventInvitee;
use App\Support\Tenancy\CurrentCompany;

/** Events as the current person sees them (CH-010), in a fixed number of queries. */
final class EventViews
{
    public function __construct(
        private readonly ProjectAccess $projects,
        private readonly Accounts $accounts,
        private readonly Profiles $profiles,
        private readonly CurrentCompany $current,
    ) {}

    /**
     * @param  list<Event>  $events
     * @return list<EventView>
     */
    public function of(array $events): array
    {
        if ($events === []) {
            return [];
        }
        $invited = [];
        foreach (EventInvitee::query()->whereIn('event_id', array_map(fn (Event $e) => $e->id, $events))
            ->orderBy('created_at')->get(['event_id', 'user_id']) as $row) {
            $invited[$row->event_id][] = $row->user_id;
        }
        $ids = array_values(array_unique(array_filter(array_merge(
            array_map(fn (Event $e) => $e->created_by, $events),
            ...array_values($invited) ?: [[]],
        ), 'is_string')));
        $names = $this->accounts->summaries($ids);
        $cards = $this->profiles->cards($ids);
        $person = function (?string $id) use ($names, $cards): ?array {
            if ($id === null || ! isset($names[$id])) {
                return null;
            }

            return ['id' => $id, 'name' => $names[$id]->name, 'photo' => ($cards[$id] ?? null)?->photo?->toArray()];
        };
        $me = $this->current->userId();
        $manages = $this->projects->manages();

        return array_map(function (Event $e) use ($person, $invited, $me, $manages): EventView {
            $mine = $e->created_by === $me;
            $may = $e->project_id === null ? $mine : ($mine || $manages);

            return new EventView(
                $e,
                array_values(array_filter(array_map($person, $invited[$e->id] ?? []))),
                $person($e->created_by),
                ['update' => $may, 'delete' => $may, 'invite' => $may],
            );
        }, $events);
    }
}
