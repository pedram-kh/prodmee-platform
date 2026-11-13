<?php

namespace App\Domain\Platform\Services;

use App\Domain\Platform\Models\AccountActivity;
use App\Domain\Platform\Models\ActivityRecord;
use App\Domain\Platform\Models\CompanyActivity;
use Illuminate\Database\Eloquent\Builder;

/**
 * Reading activity (P1-05, D4): newest first, cursor-paged. Company activity is read inside the
 * current company (fail-closed scope); account activity for one person. The caller authorises.
 */
final class ActivityLog
{
    /** @return array{entries: list<ActivityEntry>, nextCursor: string|null} */
    public function company(?string $event, ?string $actorId, ?string $cursor, int $limit): array
    {
        $query = CompanyActivity::query()
            ->when($event !== null, fn (Builder $q) => $q->where('event', $event))
            ->when($actorId !== null, fn (Builder $q) => $q->where('actor_id', $actorId));

        return $this->page($query, $cursor, $limit);
    }

    /**
     * @param  list<string>  $events
     * @return array{entries: list<ActivityEntry>, nextCursor: string|null}
     */
    public function account(string $userId, array $events, ?string $cursor, int $limit): array
    {
        return $this->page(AccountActivity::query()->where('user_id', $userId)->whereIn('event', $events), $cursor, $limit);
    }

    /**
     * @template T of ActivityRecord
     *
     * @param  Builder<T>  $query
     * @return array{entries: list<ActivityEntry>, nextCursor: string|null}
     */
    private function page(Builder $query, ?string $cursor, int $limit): array
    {
        $page = $query->orderByDesc('created_at')->orderByDesc('id')->cursorPaginate($limit, ['*'], 'cursor', $cursor);
        $entries = [];
        foreach ($page->items() as $row) {
            assert($row instanceof CompanyActivity || $row instanceof AccountActivity);
            $entries[] = new ActivityEntry(
                $row->id,
                $row->event,
                $row->actor_id,
                $row instanceof CompanyActivity ? $row->subject_type : null,
                $row instanceof CompanyActivity ? $row->subject_id : null,
                $row->properties,
                $row->created_at,
            );
        }

        return ['entries' => $entries, 'nextCursor' => $page->nextCursor()?->encode()];
    }
}
